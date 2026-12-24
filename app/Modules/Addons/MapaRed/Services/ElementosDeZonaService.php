<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use Illuminate\Support\Facades\DB;

/**
 * #3100 — qué elementos del mapa caen dentro de las regiones-zona elegidas (mapared_layers, por id).
 * Es geométrico: el polígono es el límite de la zona. Un punto cuenta si está dentro; una línea, si
 * tiene un vértice dentro o cruza el borde.
 */
class ElementosDeZonaService
{
    /** `dialog` de las capas que se cuentan. Fibra oscura y registros no tienen identificador fijo. */
    public const DIALOGS = ['site', 'route', 'junction_box', 'service_box', 'pole', 'ducto_tunel'];

    /**
     * @param  int[]  $zonaIds
     * @return array<int, array{id:int, dialog:string, project_id:?int, estado_obra:?string, fecha:?string, hilos:?int, puertos_libres:?int}>
     */
    public function elementos(array $zonaIds): array
    {
        $zonas = [];
        $regiones = DB::table('mapared_layers')->where('dialog', 'region')->whereIn('id', $zonaIds)->pluck('coords');
        foreach ($regiones as $coords) {
            $anillos = $this->lineas(json_decode($coords ?? '', true));
            if ($anillos) {
                $zonas[] = ['anillos' => $anillos, 'caja' => $this->caja(array_merge(...$anillos))];
            }
        }
        if (! $zonas) {
            return [];
        }

        $union = [
            min(array_column(array_column($zonas, 'caja'), 0)),
            min(array_column(array_column($zonas, 'caja'), 1)),
            max(array_column(array_column($zonas, 'caja'), 2)),
            max(array_column(array_column($zonas, 'caja'), 3)),
        ];

        $filas = DB::table('mapared_layers')
            ->whereIn('dialog', self::DIALOGS)
            // Sin bbox guardada (capas viejas o ductos) se revisa el trazo directamente.
            ->where(fn ($q) => $q->whereNull('bbox_min_lat')->orWhere(fn ($w) => $w
                ->where('bbox_min_lat', '<=', $union[2])->where('bbox_max_lat', '>=', $union[0])
                ->where('bbox_min_lng', '<=', $union[3])->where('bbox_max_lng', '>=', $union[1])))
            ->orderBy('id')
            ->select('id', 'dialog', 'project_id', 'estado_obra', 'created_at', 'coords')
            ->cursor();

        $dentro = [];
        foreach ($filas as $f) {
            $lineas = $this->lineas(json_decode($f->coords ?? '', true));
            if (! $lineas || ! $this->tocaAlguna($lineas, $zonas)) {
                continue;
            }
            $dentro[] = [
                'id' => (int) $f->id,
                'dialog' => $f->dialog,
                'project_id' => $f->project_id === null ? null : (int) $f->project_id,
                'estado_obra' => $f->estado_obra,
                'fecha' => $f->created_at === null ? null : substr($f->created_at, 0, 10),
            ];
        }

        return $this->conFibraYPuertos($dentro);
    }

    /**
     * #3202 — tamaño de fibra (rutas) y puertos libres (cajas de servicio), todo por id. Sin dato = null.
     * Tamaño: cable ligado a la ruta; si no hay, sus hilos dibujados. Puertos: las salidas de splitter de la caja;
     * si no tiene, sus puertos `nap_salida`.
     */
    private function conFibraYPuertos(array $elementos): array
    {
        $ids = fn (string $dialog) => array_column(array_filter($elementos, fn ($e) => $e['dialog'] === $dialog), 'id');
        $rutas = $ids('route');
        $cajas = $ids('service_box');

        $cables = $dibujados = $salidas = $puertos = collect();
        if ($rutas) {
            $cables = DB::table('mapared_cables')->whereIn('ruta_layer_id', $rutas)->pluck('numero_hilos', 'ruta_layer_id');
            $dibujados = DB::table('mapared_fibers')->whereIn('fiber_id', $rutas)->groupBy('fiber_id')
                ->selectRaw('fiber_id, count(*) as n')->pluck('n', 'fiber_id');
        }
        if ($cajas) {
            $libres = "sum(estado = 'libre') as n";
            $salidas = DB::table('mapared_caja_salidas')->whereIn('layer_id', $cajas)->groupBy('layer_id')
                ->selectRaw("layer_id, $libres")->pluck('n', 'layer_id');
            $puertos = DB::table('mapared_puertos')->where('puertable_type', MapaRedLayer::class)
                ->where('rol', MapaRedPuerto::ROL_NAP_SALIDA)->whereIn('puertable_id', $cajas)->groupBy('puertable_id')
                ->selectRaw("puertable_id, $libres")->pluck('n', 'puertable_id');
        }

        return array_map(function (array $e) use ($cables, $dibujados, $salidas, $puertos) {
            $hilos = (int) ($cables[$e['id']] ?? 0) ?: (int) ($dibujados[$e['id']] ?? 0);
            $libres = $salidas[$e['id']] ?? $puertos[$e['id']] ?? null;

            return $e + ['hilos' => $hilos ?: null, 'puertos_libres' => $libres === null ? null : (int) $libres];
        }, $elementos);
    }

    private function tocaAlguna(array $lineas, array $zonas): bool
    {
        $caja = $this->caja(array_merge(...$lineas));
        foreach ($zonas as $zona) {
            [$sur, $oeste, $norte, $este] = $zona['caja'];
            if ($caja[0] > $norte || $caja[2] < $sur || $caja[1] > $este || $caja[3] < $oeste) {
                continue;
            }
            foreach ($lineas as $linea) {
                foreach ($linea as $i => $p) {
                    if ($this->dentro($p, $zona['anillos'])) {
                        return true;
                    }
                    if ($i > 0 && $this->cruzaBorde($linea[$i - 1], $p, $zona['anillos'])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** Aplana coords (punto, línea o anillos anidados) a listas de [lat, lng]. Un (0, 0) es dato vacío. */
    private function lineas(mixed $c): array
    {
        if (! is_array($c)) {
            return [];
        }
        if ($p = $this->punto($c)) {
            return [[$p]];
        }
        $linea = [];
        $lineas = [];
        foreach ($c as $hijo) {
            if (is_array($hijo) && ($p = $this->punto($hijo))) {
                $linea[] = $p;
            } else {
                array_push($lineas, ...$this->lineas($hijo));
            }
        }
        if ($linea) {
            $lineas[] = $linea;
        }

        return $lineas;
    }

    private function punto(array $c): ?array
    {
        $lat = $c['lat'] ?? $c[0] ?? null;
        $lng = $c['lng'] ?? $c[1] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng) || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
            return null;
        }

        return [(float) $lat, (float) $lng];
    }

    /** [sur, oeste, norte, este] */
    private function caja(array $puntos): array
    {
        $lats = array_column($puntos, 0);
        $lngs = array_column($puntos, 1);

        return [min($lats), min($lngs), max($lats), max($lngs)];
    }

    /** Trazado de rayo sobre todos los anillos (regla par-impar: un hueco queda fuera). */
    private function dentro(array $p, array $anillos): bool
    {
        $dentro = false;
        foreach ($anillos as $a) {
            for ($i = 0, $n = count($a), $j = $n - 1; $i < $n; $j = $i++) {
                if (($a[$i][0] > $p[0]) !== ($a[$j][0] > $p[0])
                    && $p[1] < ($a[$j][1] - $a[$i][1]) * ($p[0] - $a[$i][0]) / ($a[$j][0] - $a[$i][0]) + $a[$i][1]) {
                    $dentro = ! $dentro;
                }
            }
        }

        return $dentro;
    }

    private function cruzaBorde(array $p, array $q, array $anillos): bool
    {
        $giro = fn (array $a, array $b, array $c) => ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
        foreach ($anillos as $a) {
            for ($i = 0, $n = count($a), $j = $n - 1; $i < $n; $j = $i++) {
                if ($giro($p, $q, $a[$i]) * $giro($p, $q, $a[$j]) < 0 && $giro($a[$i], $a[$j], $p) * $giro($a[$i], $a[$j], $q) < 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
