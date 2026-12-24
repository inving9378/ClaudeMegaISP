<?php

namespace App\Modules\Addons\MapaRed\Support;

use Illuminate\Support\Facades\DB;

/**
 * #2499 — entradas de cable (`mapared_layers_routes`) cuya capa queda a más de OtrosExtremosCaja::TOLERANCIA_M del trazo
 * del cable: captura doble (el cable ya tiene su entrada válida en la caja correcta, sobre el trazo) que corta la ruta
 * encendida. Esta clase lee, respalda, aplica y revierte; el comando solo la orquesta.
 */
class EntradasFueraDelTrazo
{
    /** Tablas que referencian una entrada: [tabla, columna]. */
    public const DEPENDIENTES = [
        ['mapared_caja_hilos', 'entrada_id'],
        ['mapared_caja_hilos', 'destino_entrada_id'],
        ['mapared_asignaciones_hilo', 'entrada_id'],
        ['mapared_site_entrada_cables', 'entrada_id'],
        ['mapared_rutas_rejilla', 'entrada_id'],
        ['mapared_fibers_cut', 'route_id'], // las fusiones de la entrada: fibers_cut.route_id = id de la entrada
        ['mapared_devices_ports_connections', 'from_route_id'], // conexiones hilo ↔ puerto por esa entrada
        ['mapared_devices_ports_connections', 'to_route_id'],
    ];

    public const TABLAS = ['mapared_layers_routes', 'mapared_caja_hilos', 'mapared_asignaciones_hilo', 'mapared_site_entrada_cables', 'mapared_rutas_rejilla', 'mapared_fibers_cut', 'mapared_devices_ports_connections'];

    /**
     * @return array<int,array> una fila por entrada fuera del trazo: id, cable, capa, dialog, input, metros, valida (hay otra
     *                          entrada del cable sobre el trazo) y dep (conteo por tabla.columna)
     */
    public function buscar(): array
    {
        $filas = DB::table('mapared_layers_routes')->get(['id', 'route_id', 'layer_id', 'input']);
        $ids = $filas->pluck('layer_id')->merge($filas->pluck('route_id'))->unique()->values()->all();
        $capas = [];
        foreach (array_chunk($ids, 500) as $lote) {
            foreach (DB::table('mapared_layers')->whereIn('id', $lote)->get(['id', 'dialog', 'lat', 'lng', 'coords']) as $c) {
                $capas[$c->id] = $c;
            }
        }
        $lineas = [];
        $medidas = []; // [fila id] => metros al trazo | null
        foreach ($filas as $f) {
            $cab = $capas[$f->route_id] ?? null;
            $c = $capas[$f->layer_id] ?? null;
            if (! $cab || ! $c || $f->layer_id === $f->route_id) {
                continue;
            }
            $lineas[$f->route_id] ??= OtrosExtremosCaja::linea($cab->coords);
            $l = $lineas[$f->route_id];
            $p = $this->punto($c);
            if (count($l) < 2 || $p === null) {
                continue;
            }
            $cos = cos(deg2rad($p[1]));
            $lm = array_map(fn ($q) => OtrosExtremosCaja::metros($q, $cos), $l);
            $medidas[$f->id] = OtrosExtremosCaja::distancia($lm, OtrosExtremosCaja::metros($p, $cos));
        }
        $validasPorCable = [];
        foreach ($filas as $f) {
            if (isset($medidas[$f->id]) && $medidas[$f->id] <= OtrosExtremosCaja::TOLERANCIA_M) {
                $validasPorCable[$f->route_id] = ($validasPorCable[$f->route_id] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($filas as $f) {
            $m = $medidas[$f->id] ?? null;
            if ($m === null || $m <= OtrosExtremosCaja::TOLERANCIA_M) {
                continue;
            }
            $dep = [];
            foreach (self::DEPENDIENTES as [$t, $col]) {
                $dep["{$t}.{$col}"] = DB::table($t)->where($col, $f->id)->count();
            }
            $out[] = ['id' => (int) $f->id, 'cable' => (int) $f->route_id, 'capa' => (int) $f->layer_id, 'dialog' => $capas[$f->layer_id]->dialog,
                'input' => $f->input, 'metros' => (int) round($m), 'validas_en_cable' => $validasPorCable[$f->route_id] ?? 0, 'dep' => $dep];
        }

        return $out;
    }

    /**
     * Una captura doble de verdad: el cable conserva al menos una entrada válida sobre el trazo Y la fila no sostiene nada
     * (ninguna fusión, asignación, entrada de site ni ruta de rejilla depende de ella). Una fuera del trazo con fusiones
     * es una caja mal ubicada, no un duplicado: no se toca.
     */
    public function esCapturaDoble(array $fila): bool
    {
        return $fila['validas_en_cable'] > 0 && array_sum($fila['dep']) === 0;
    }

    /** Filas completas (entradas y dependientes) de las entradas dadas, para el respaldo JSON. */
    public function snapshot(array $ids): array
    {
        $s = ['mapared_layers_routes' => DB::table('mapared_layers_routes')->whereIn('id', $ids)->get()->map(fn ($r) => (array) $r)->all()];
        foreach (self::DEPENDIENTES as [$t, $col]) {
            foreach (DB::table($t)->whereIn($col, $ids)->get() as $r) {
                $s[$t][$r->id] = (array) $r;
            }
        }
        foreach ($s as $t => $rows) {
            $s[$t] = array_values($rows);
        }

        return $s;
    }

    /** Borra las entradas y lo que depende de ellas. Devuelve filas borradas por tabla. */
    public function aplicar(array $ids): array
    {
        $n = [];
        DB::transaction(function () use ($ids, &$n) {
            foreach (self::DEPENDIENTES as [$t, $col]) {
                $n[$t] = ($n[$t] ?? 0) + DB::table($t)->whereIn($col, $ids)->delete();
            }
            $n['mapared_layers_routes'] = DB::table('mapared_layers_routes')->whereIn('id', $ids)->delete();
        });

        return $n;
    }

    /** Reinserta lo del respaldo JSON (sin pisar lo que exista). Devuelve filas insertadas por tabla. */
    public function revertir(array $snapshot): array
    {
        $n = [];
        DB::transaction(function () use ($snapshot, &$n) {
            foreach (array_merge(['mapared_layers_routes'], array_diff(self::TABLAS, ['mapared_layers_routes'])) as $t) {
                $n[$t] = 0;
                foreach ($snapshot[$t] ?? [] as $r) {
                    $n[$t] += DB::table($t)->insertOrIgnore($r);
                }
            }
        });

        return $n;
    }

    /** Conteos de control: total de cada tabla tocada. */
    public function conteos(): array
    {
        return collect(self::TABLAS)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    private function punto(object $c): ?array
    {
        if (is_numeric($c->lat ?? null) && is_numeric($c->lng ?? null)) {
            return [(float) $c->lng, (float) $c->lat];
        }
        $x = json_decode($c->coords ?? 'null', true);

        return is_array($x) && isset($x['lat'], $x['lng']) ? [(float) $x['lng'], (float) $x['lat']] : null;
    }
}
