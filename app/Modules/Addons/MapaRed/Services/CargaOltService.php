<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Contracts\FuenteDatosOlt;

/**
 * #3104 — carga ESTIMADA de una OLT: ONU activas (en línea) por puerto PON contra la capacidad nominal
 * (config mapared.carga_olt). No es tráfico real. Solo lee la copia local por el contrato FuenteDatosOlt;
 * nunca consulta el equipo.
 */
class CargaOltService
{
    public function __construct(private FuenteDatosOlt $fuente)
    {
    }

    /**
     * Puertos = los sincronizados más los que solo aparecen en ONUs. `null` si la OLT no tiene ninguno.
     *
     * @return array{capacidad_por_puerto:int, activas:int, registradas:int, capacidad:int, pct:float, puertos:array}|null
     */
    public function estimar(int $oltId): ?array
    {
        $capacidad = max(1, (int) config('mapared.carga_olt.onus_por_puerto', 128));
        $puertos = [];
        foreach ($this->fuente->puertosPon($oltId) as $p) {
            $puertos["{$p['slot']}/{$p['puerto']}"] = ['slot' => $p['slot'], 'puerto' => $p['puerto'], 'activas' => 0, 'registradas' => 0];
        }
        foreach ($this->fuente->onus($oltId) as $o) {
            $k = "{$o['slot']}/{$o['puerto']}";
            $puertos[$k] ??= ['slot' => $o['slot'], 'puerto' => $o['puerto'], 'activas' => 0, 'registradas' => 0];
            $puertos[$k]['registradas']++;
            $puertos[$k]['activas'] += $o['estado'] === 'Online' ? 1 : 0;
        }
        if ($puertos === []) {
            return null;
        }
        $pct = fn (int $n, int $de) => round($n * 100 / $de, 1);
        $puertos = array_map(fn ($p) => $p + ['pct' => $pct($p['activas'], $capacidad)], array_values($puertos));
        // El más cargado primero; a igual carga, por tarjeta y puerto.
        usort($puertos, fn ($a, $b) => [$b['activas'], $a['slot'], $a['puerto']] <=> [$a['activas'], $b['slot'], $b['puerto']]);
        $activas = array_sum(array_column($puertos, 'activas'));
        $total = $capacidad * count($puertos);

        return [
            'capacidad_por_puerto' => $capacidad,
            'activas' => $activas,
            'registradas' => array_sum(array_column($puertos, 'registradas')),
            'capacidad' => $total,
            'pct' => $pct($activas, $total),
            'puertos' => $puertos,
        ];
    }
}
