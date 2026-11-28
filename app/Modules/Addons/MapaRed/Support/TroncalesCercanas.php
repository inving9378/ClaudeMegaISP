<?php

namespace App\Modules\Addons\MapaRed\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #1903 (fase 1 de #1893) — troncales (mapared_layers dialog=route) cuyo trazo pasa a <= radio de las
 * coordenadas de un site. Solo lectura. Distancia punto-polilínea con proyección local equirectangular
 * (error despreciable a <1 km). Hilos: `mapared_fibers.fiber_id` = id de la capa; ocupado = fibra con
 * fila `close` en `mapared_fibers_cut`.
 */
class TroncalesCercanas
{
    private const R = 6371008.8;

    public static function radioPorDefecto(): int
    {
        return (int) config('mapared.troncales_cercanas.radio_m', 200);
    }

    public static function radioMaximo(): int
    {
        return (int) config('mapared.troncales_cercanas.radio_max_m', 1000);
    }

    /** @return array<int,array<string,mixed>> ordenadas por distancia ascendente */
    public static function listar(float $lat, float $lng, ?int $radio = null): array
    {
        $radio = max(1, min($radio ?? self::radioPorDefecto(), self::radioMaximo()));
        $dLat = rad2deg($radio / self::R);
        $dLng = $dLat / max(cos(deg2rad($lat)), 0.01);

        // Pre-filtro por caja usando el centro (lat/lng) no basta para rutas largas: se filtra por bbox si existe,
        // y las rutas sin bbox se evalúan por coords.
        $capas = DB::table('mapared_layers')->where('dialog', 'route')->whereNotNull('coords')
            ->where(function ($q) use ($lat, $lng, $dLat, $dLng) {
                $q->whereNull('bbox_min_lat')->orWhere(function ($w) use ($lat, $lng, $dLat, $dLng) {
                    $w->where('bbox_min_lat', '<=', $lat + $dLat)->where('bbox_max_lat', '>=', $lat - $dLat)
                        ->where('bbox_min_lng', '<=', $lng + $dLng)->where('bbox_max_lng', '>=', $lng - $dLng);
                });
            })->get(['id', 'coords', 'data', 'text']);

        return self::medir($capas, $lat, $lng, $radio);
    }

    /**
     * #2060 — troncales cuyo nombre contiene `$texto` (sin mayúsculas ni acentos), a CUALQUIER distancia.
     *
     * @return array<int,array<string,mixed>> las `$limite` más cercanas, por distancia ascendente
     */
    public static function buscarPorNombre(float $lat, float $lng, string $texto, int $limite = 50): array
    {
        $aguja = self::comparable($texto);
        if ($aguja === '') {
            return [];
        }
        // Primero solo nombres (el trazo pesa): se leen las coords únicamente de las que coinciden.
        $ids = [];
        foreach (DB::table('mapared_layers')->where('dialog', 'route')->whereNotNull('coords')->select('id', 'data', 'text')->cursor() as $c) {
            if (str_contains(self::comparable(self::nombre($c)), $aguja)) {
                $ids[] = $c->id;
            }
        }
        if (! $ids) {
            return [];
        }
        $capas = DB::table('mapared_layers')->whereIn('id', $ids)->get(['id', 'coords', 'data', 'text']);

        return array_slice(self::medir($capas, $lat, $lng, INF), 0, $limite);
    }

    /** Nombre visible de una ruta dibujada: `data.name`, si no `text`, si no «Ruta N». */
    public static function nombre(object $capa): string
    {
        $data = json_decode((string) $capa->data, true);

        return is_array($data) && ($data['name'] ?? '') !== '' ? (string) $data['name'] : ($capa->text ?: 'Ruta ' . $capa->id);
    }

    private static function comparable(string $s): string
    {
        return trim(mb_strtolower(Str::ascii($s)));
    }

    /** @return array<int,array<string,mixed>> */
    private static function medir(iterable $capas, float $lat, float $lng, float $radio): array
    {
        $cerca = [];
        foreach ($capas as $c) {
            $pts = self::puntos($c->coords);
            if (count($pts) < 2) {
                continue;
            }
            $d = self::distanciaAPolilinea($lat, $lng, $pts);
            if ($d <= $radio) {
                $cerca[$c->id] = [
                    'id' => (int) $c->id,
                    'nombre' => self::nombre($c),
                    'distancia_m' => round($d, 1),
                    // #1904: trazo [lat,lng] para la vista previa en el mapa (aditivo)
                    'trazo' => $pts,
                ];
            }
        }
        if (! $cerca) {
            return [];
        }

        $totales = DB::table('mapared_fibers')->whereIn('fiber_id', array_keys($cerca))->groupBy('fiber_id')
            ->select('fiber_id', DB::raw('count(*) as total'))->pluck('total', 'fiber_id');
        $ocupados = DB::table('mapared_fibers as f')->join('mapared_fibers_cut as k', 'k.fiber_id', '=', 'f.id')
            ->whereIn('f.fiber_id', array_keys($cerca))->where('k.state', 'close')->groupBy('f.fiber_id')
            ->select('f.fiber_id', DB::raw('count(distinct f.id) as n'))->pluck('n', 'f.fiber_id');

        foreach ($cerca as $id => &$t) {
            $t['hilos_total'] = (int) ($totales[$id] ?? 0);
            $t['hilos_libres'] = max(0, $t['hilos_total'] - (int) ($ocupados[$id] ?? 0));
        }
        unset($t);
        $lista = array_values($cerca);
        usort($lista, fn ($a, $b) => $a['distancia_m'] <=> $b['distancia_m']);

        return $lista;
    }

    /** @return array<int,array{0:float,1:float}> [lat,lng] válidos */
    public static function puntos(?string $coords): array
    {
        $arr = json_decode((string) $coords, true);
        if (! is_array($arr)) {
            return [];
        }
        $out = [];
        foreach ($arr as $p) {
            if (is_array($p) && isset($p['lat'], $p['lng']) && is_numeric($p['lat']) && is_numeric($p['lng'])) {
                $out[] = [(float) $p['lat'], (float) $p['lng']];
            }
        }

        return $out;
    }

    /** Distancia mínima (m) del punto a la polilínea. */
    public static function distanciaAPolilinea(float $lat, float $lng, array $pts): float
    {
        $k = cos(deg2rad($lat));
        $min = INF;
        for ($i = 0, $n = count($pts) - 1; $i < $n; $i++) {
            $ax = deg2rad($pts[$i][1] - $lng) * $k * self::R;
            $ay = deg2rad($pts[$i][0] - $lat) * self::R;
            $bx = deg2rad($pts[$i + 1][1] - $lng) * $k * self::R;
            $by = deg2rad($pts[$i + 1][0] - $lat) * self::R;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $l2 = $dx * $dx + $dy * $dy;
            $t = $l2 > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $l2)) : 0;
            $min = min($min, hypot($ax + $t * $dx, $ay + $t * $dy));
        }

        return $min;
    }
}
