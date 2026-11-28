<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlPriorityConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** #2206 — versiones de la configuración de prioridades. Pesos y umbrales son decisión de dirección. */
class ConfiguracionPrioridad
{
    public function __construct(private FiltroTextoSensible $filtro)
    {
    }

    /** Versión 1: pesos definidos en #2198; umbrales, escalamientos y tope son la propuesta inicial. */
    public static function inicial(): array
    {
        return [
            'pesos' => [
                'criticidad_operativa' => 25, 'impacto_economico' => 20, 'seguridad_cumplimiento' => 20,
                'dependencias' => 20, 'impacto_clientes' => 10, 'urgencia' => 5,
            ],
            'umbrales' => ['P0' => 80, 'P1' => 60, 'P2' => 40, 'P3' => 20],
            'escalamientos' => [
                'seguridad' => 'P0', 'perdida_datos' => 'P0', 'facturacion' => 'P1', 'afectacion_grave' => 'P0',
            ],
            'tope_desbloqueos' => 5,
            'notas' => 'Pesos definidos en #2198. Umbrales, escalamientos y tope: propuesta inicial.',
        ];
    }

    public function crearVersion(array $definicion, int $userId): DevctlPriorityConfig
    {
        $reglas = [
            'notas'            => ['required', 'string', 'min:3', 'max:2000'],
            'tope_desbloqueos' => ['required', 'integer', 'between:1,100'],
            'pesos'            => ['required', 'array'],
            'umbrales'         => ['required', 'array'],
            'escalamientos'    => ['required', 'array'],
        ];
        foreach (array_keys(CalculadoraPrioridad::FACTORES) as $f) {
            $reglas["pesos.{$f}"] = ['required', 'numeric', 'between:0,100'];
        }
        foreach (['P0', 'P1', 'P2', 'P3'] as $n) {
            $reglas["umbrales.{$n}"] = ['required', 'numeric', 'between:0,100'];
        }
        foreach (array_keys(CalculadoraPrioridad::ESCALAMIENTOS) as $e) {
            $reglas["escalamientos.{$e}"] = ['required', Rule::in(CalculadoraPrioridad::NIVELES)];
        }
        // validate() solo devuelve las claves con regla: nada extra llega a la tabla.
        $d = Validator::make($definicion, $reglas)->validate();

        $suma = array_sum($d['pesos']);
        if (abs($suma - 100) > 0.001) {
            throw ValidationException::withMessages(['pesos' => "Los pesos deben sumar 100 (suman {$suma})."]);
        }
        $u = $d['umbrales'];
        if (! ($u['P0'] > $u['P1'] && $u['P1'] > $u['P2'] && $u['P2'] > $u['P3'])) {
            throw ValidationException::withMessages(['umbrales' => 'Los umbrales deben bajar de P0 a P3.']);
        }
        $this->filtro->exigirLimpio(['notas' => $d['notas']]);

        return DB::transaction(function () use ($d, $userId) {
            $ultima = (int) DevctlPriorityConfig::query()->lockForUpdate()->max('version');

            return DevctlPriorityConfig::create($d + ['version' => $ultima + 1, 'creada_por_id' => $userId]);
        });
    }
}
