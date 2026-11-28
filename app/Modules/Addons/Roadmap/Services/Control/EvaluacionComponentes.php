<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlAssessment;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlCriterion;
use App\Modules\Addons\Roadmap\Models\DevctlFeature;
use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2201 — registra evaluaciones (siempre agregando) y arma la entrada de la calculadora con la
 * metodología activa. No lee items del roadmap: cerrar tareas no puntúa.
 */
class EvaluacionComponentes
{
    private const PERMISO = 'roadmap.control.evaluar';

    public function __construct(private CalculadoraMadurez $calculadora, private FiltroTextoSensible $filtro)
    {
    }

    /** «cumple» exige al menos una evidencia vigente (#2202). */

    public function registrar(
        DevctlComponent $componente,
        string $criterio,
        string $resultado,
        ?string $justificacion,
        User $persona,
        array $evidencias = []
    ): DevctlAssessment {
        if (! $persona->can(self::PERMISO)) {
            $this->rechazar('resultado', 'No tiene permiso para evaluar.');
        }
        if (! in_array($resultado, DevctlAssessment::RESULTADOS, true)) {
            $this->rechazar('resultado', 'Resultado no válido.');
        }
        $justificacion = trim((string) $justificacion) ?: null;
        if ($resultado === 'no_aplica' && $justificacion === null) {
            $this->rechazar('justificacion', '«No aplica» requiere justificación.');
        }
        $this->filtro->exigirLimpio(['justificacion' => $justificacion]);

        $evidencias = array_values(array_unique(array_map('intval', $evidencias)));
        $propias = $componente->evidencias()->whereIn('id', $evidencias)->get();
        if ($propias->count() !== count($evidencias)) {
            $this->rechazar('evidencias', 'Hay evidencias que no son de este componente.');
        }
        $version = $componente->fresh()->version_actual;
        if ($resultado === 'cumple' && ! $propias->contains(fn ($e) => $e->vigencia($version) === 'vigente')) {
            $this->rechazar('evidencias', 'Calificar «cumple» exige una evidencia vigente de la versión actual.');
        }

        $metodologia = DevctlMethodology::activa() ?? $this->rechazar('criterio', 'No hay metodología activa.');
        $c = $metodologia->criterios()->where('clave', $criterio)->first();
        if (! $c || ! $c->aplicaA($componente->tipo)) {
            $this->rechazar('criterio', 'El criterio no existe para este tipo de componente.');
        }

        return DB::transaction(function () use ($componente, $metodologia, $c, $resultado, $justificacion, $persona, $evidencias) {
            $evaluacion = DevctlAssessment::create([
                'component_id'    => $componente->id,
                'methodology_id'  => $metodologia->id,
                'criterion_id'    => $c->id,
                'criterio_clave'  => $c->clave,
                'criterio_huella' => $c->huella(),
                'resultado'       => $resultado,
                'justificacion'   => $justificacion,
                'evaluado_por_id' => $persona->id,
            ]);
            $evaluacion->evidencias()->attach($evidencias);

            return $evaluacion;
        });
    }

    /**
     * Sin metodología activa devuelve null: no hay con qué calcular. `$version` es la versión contra la
     * que se mide la vigencia de la evidencia; sin indicarla, la que hoy declara el componente.
     */
    public function calcular(DevctlComponent $componente, ?string $version = null): ?array
    {
        $version ??= $componente->fresh()?->version_actual;

        return $this->calcularLote([$componente->id => [$componente->tipo, $version]])[$componente->id] ?? null;
    }

    /**
     * #2204 — el cálculo para una página de componentes, cada uno contra la versión que hoy declara.
     *
     * @param  iterable<DevctlComponent>  $componentes
     * @return array<int, array> por id de componente; vacío si no hay metodología activa
     */
    public function calcularVarios(iterable $componentes): array
    {
        $lote = [];
        foreach ($componentes as $c) {
            $lote[$c->id] = [$c->tipo, $c->version_actual];
        }

        return $this->calcularLote($lote);
    }

    /**
     * #2203 — el mismo cálculo para muchos componentes con un número fijo de consultas.
     *
     * @param array<int, array{0: string, 1: ?string}> $componentes id => [tipo, versión a demostrar]
     * @return array<int, array> id => cálculo; vacío sin metodología activa
     */
    public function calcularLote(array $componentes): array
    {
        $metodologia = $componentes === [] ? null : DevctlMethodology::activa();
        if (! $metodologia) {
            return [];
        }
        $metodologia->load('dimensiones', 'criterios');
        $arreglo = $this->arreglo($metodologia);
        $ids = array_keys($componentes);

        // La vigente de cada criterio es la última, aunque se haya hecho con una versión anterior.
        $ultimas = DevctlAssessment::query()
            ->selectRaw('MAX(id)')->whereIn('component_id', $ids)->groupBy('component_id', 'criterio_clave');
        $evaluaciones = DevctlAssessment::query()->with('evidencias')->whereIn('id', $ultimas)->get()
            ->groupBy('component_id');
        $funcionalidades = DevctlFeature::query()->toBase()
            ->whereIn('component_id', $ids)->get(['component_id', 'comprometida', 'estado'])->groupBy('component_id');

        $salida = [];
        foreach ($componentes as $id => [$tipo, $version]) {
            $propias = [];
            foreach ($evaluaciones->get($id, []) as $e) {
                $propias[$e->criterio_clave] = [
                    'id'              => $e->id,
                    'resultado'       => $e->resultado,
                    'justificacion'   => $e->justificacion,
                    'huella'          => $e->criterio_huella,
                    'evaluado_por_id' => $e->evaluado_por_id,
                    'fecha'           => $e->created_at?->toIso8601String(),
                    // Basta una evidencia vigente; si todas vencieron o son de otra versión, es histórica.
                    'evidencia'       => $e->evidencias->isEmpty() ? 'sin_evidencia'
                        : ($e->evidencias->contains(fn ($v) => $v->vigencia($version) === 'vigente') ? 'vigente' : 'historica'),
                ];
            }
            $salida[$id] = $this->calculadora->calcular(
                $arreglo,
                $tipo,
                $propias,
                collect($funcionalidades->get($id, []))->map(fn ($f) => (array) $f)->all()
            );
        }

        return $salida;
    }

    private function arreglo(DevctlMethodology $m): array
    {
        $dimensiones = $m->dimensiones->keyBy('id');

        return [
            'version'           => $m->version,
            'niveles_aprobados' => $m->nivelesAprobados(),
            'niveles'           => $m->niveles ?? [],
            'dimensiones'       => $m->dimensiones->map(fn ($d) => [
                'clave' => $d->clave, 'nombre' => $d->nombre, 'peso' => $d->peso,
            ])->all(),
            'criterios'         => $m->criterios->map(fn (DevctlCriterion $c) => [
                'clave'            => $c->clave,
                'dimension'        => $dimensiones[$c->dimension_id]->clave,
                'nombre'           => $c->nombre,
                'peso'             => $c->peso,
                'tipos'            => $c->tipos_componente,
                'nivel'            => $c->nivel_obligatorio,
                'bloqueante'       => $c->bloqueante,
                'produccion'       => $c->para_produccion,
                'comercializacion' => $c->para_comercializacion,
                'terminado'        => $c->en_definicion_terminado,
                'huella'           => $c->huella(),
            ])->all(),
        ];
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
