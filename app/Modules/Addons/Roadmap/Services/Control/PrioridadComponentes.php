<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlDependency;
use App\Modules\Addons\Roadmap\Models\DevctlPriorityConfig;
use App\Modules\Addons\Roadmap\Models\DevctlPriorityScore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * #2206 — calificación de prioridad hecha por una persona y su cálculo vigente (última calificación +
 * configuración, criticidad y dependencias de hoy). No toca roadmap_items: ni priority ni despacho.
 */
class PrioridadComponentes
{
    public function __construct(
        private CalculadoraPrioridad $calculadora,
        private SiguienteAccion $siguiente,
        private FiltroTextoSensible $filtro
    ) {
    }

    /** Cada registro es la calificación completa: reemplaza a la anterior, que queda como historial. */
    public function registrar(DevctlComponent $componente, array $datos, int $userId): DevctlPriorityScore
    {
        $declarables = implode(',', CalculadoraPrioridad::DECLARABLES);
        $escalamientos = implode(',', array_keys(CalculadoraPrioridad::ESCALAMIENTOS));
        $d = Validator::make($datos, [
            'factores'                 => ['nullable', "array:{$declarables}"],
            'factores.*.nivel'         => ['required', Rule::in(array_keys(CalculadoraPrioridad::ESCALA))],
            'factores.*.justificacion' => ['required', 'string', 'min:3', 'max:1000'],
            'escalamientos'            => ['nullable', "array:{$escalamientos}"],
            'escalamientos.*'          => ['required', 'string', 'min:3', 'max:1000'],
            'esfuerzo'                 => ['nullable', Rule::in(CalculadoraPrioridad::ESFUERZOS)],
            'ajuste_nivel'             => ['nullable', Rule::in(CalculadoraPrioridad::NIVELES)],
            'motivo'                   => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'motivo.required' => 'Escribe el motivo: ninguna calificación ni ajuste se guarda sin él.',
        ])->validate();

        // validate() deja pasar claves hermanas de «nivel»: solo se guarda lo previsto.
        $factores = array_map(
            fn ($f) => ['nivel' => $f['nivel'], 'justificacion' => $f['justificacion']],
            $d['factores'] ?? []
        );
        $escala = $d['escalamientos'] ?? [];

        $textos = ['motivo' => $d['motivo']];
        foreach ($factores as $clave => $f) {
            $textos["factores.{$clave}.justificacion"] = $f['justificacion'];
        }
        foreach ($escala as $clave => $texto) {
            $textos["escalamientos.{$clave}"] = $texto;
        }
        $this->filtro->exigirLimpio($textos);

        return DB::transaction(function () use ($componente, $d, $factores, $escala, $userId) {
            $c = DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $config = $this->configuracion();
            $declarado = [
                'factores'      => $factores,
                'escalamientos' => $escala,
                'esfuerzo'      => $d['esfuerzo'] ?? 'sin_informacion',
                'ajuste_nivel'  => $d['ajuste_nivel'] ?? null,
                'motivo'        => $d['motivo'],
            ];
            $resultado = $this->calcular($c, $config, $declarado, $this->desbloqueos()[$c->id] ?? null);

            $score = DevctlPriorityScore::create($declarado + [
                'component_id'      => $c->id,
                'config_id'         => $config->id,
                'resultado'         => $resultado,
                'registrado_por_id' => $userId,
            ]);
            DevctlComponentHistory::create([
                'component_id' => $c->id,
                'evento'       => 'prioridad',
                'cambios'      => [
                    'prioridad' => $resultado['nivel'], 'puntaje' => $resultado['puntaje'],
                    'ajuste'    => $declarado['ajuste_nivel'], 'motivo' => $d['motivo'],
                ],
                'origen'       => 'persona',
                'user_id'      => $userId,
            ]);

            return $score;
        });
    }

    public function calcular(DevctlComponent $c, DevctlPriorityConfig $config, array $declarado, ?int $desbloquea): array
    {
        return $this->calculadora->calcular(
            $config->only(['version', 'pesos', 'umbrales', 'escalamientos', 'tope_desbloqueos']),
            $c->criticidad,
            $desbloquea,
            $declarado
        );
    }

    /** Lo declarado en una calificación guardada, en la forma que espera el cálculo. */
    public function declarado(?DevctlPriorityScore $s): array
    {
        return $s === null ? [] : [
            'factores'      => $s->factores ?? [],
            'escalamientos' => $s->escalamientos ?? [],
            'esfuerzo'      => $s->esfuerzo,
            'ajuste_nivel'  => $s->ajuste_nivel,
            'motivo'        => $s->motivo,
        ];
    }

    public function configuracion(): DevctlPriorityConfig
    {
        $config = DevctlPriorityConfig::vigente();
        if ($config === null) {
            throw ValidationException::withMessages(['configuracion' => 'No hay configuración de prioridades.']);
        }

        return $config;
    }

    /** Aristas de dependencias en la forma de SiguienteAccion. Las de componentes fuera del plan no esperan. */
    public function aristas(?array $activos = null): array
    {
        $activos ??= $this->consultaActivos()->pluck('id')->all();
        $activos = array_flip($activos);

        return DevctlDependency::query()->orderBy('id')
            ->get(['component_id', 'depende_de_id', 'exigencia', 'estado', 'situacion'])
            ->filter(fn ($d) => isset($activos[$d->component_id]))
            ->map(fn ($d) => [
                'de' => (int) $d->component_id, 'a' => (int) $d->depende_de_id,
                'exigencia' => $d->exigencia, 'estado' => $d->estado, 'situacion' => $d->situacion,
            ])->values()->all();
    }

    /** Componentes que entran a la priorización: presentes y no excluidos ni retirados. */
    public function consultaActivos()
    {
        return DevctlComponent::query()->whereNull('desaparecido_at')
            ->whereNotIn('clasificacion', ['excluido', 'obsoleto', 'reemplazado']);
    }

    private function desbloqueos(): array
    {
        return $this->siguiente->desbloqueos($this->aristas());
    }
}
