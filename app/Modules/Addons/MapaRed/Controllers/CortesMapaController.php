<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * #1703 (S8 de #1695) — cortes de hilo marcados en una caja, para dibujarlos en el mapa como tramo roto
 * de la troncal. Solo lectura: lee mapared_fibers_cut (fuente única, decisión P2) filtrado a los marcados desde caja y llega TODO en una
 * sola petición con 3 consultas (cortes, hilos, capas), sin una por ruta.
 */
class CortesMapaController extends Controller
{
    public function index(): JsonResponse
    {
        // #1759: solo los cortes marcados desde una caja de servicio (fila en mapared_caja_hilos con estado corte,
        // misma caja y mismo hilo). Los cortes viejos de mapared_fibers_cut no se devuelven ni se borran.
        $cortes = DB::table('mapared_fibers_cut as c')
            ->join('mapared_caja_hilos as h', fn ($j) => $j->on('h.layer_id', '=', 'c.layer_id')->on('h.fiber_id', '=', 'c.fiber_id'))
            ->where('h.estado', 'corte')
            ->get(['c.fiber_id', 'c.layer_id', 'c.state']);
        if ($cortes->isEmpty()) {
            return response()->json(['cortes' => []]);
        }
        $hilos = DB::table('mapared_fibers')->whereIn('id', $cortes->pluck('fiber_id')->unique())
            ->get(['id', 'buffer', 'number', 'color', 'fiber_id'])->keyBy('id');
        $ids = $cortes->pluck('layer_id')->merge($hilos->pluck('fiber_id'))->filter()->unique();
        $capas = DB::table('mapared_layers')->whereIn('id', $ids)->get(['id', 'text', 'label', 'coords', 'lat', 'lng'])->keyBy('id');

        // Un tramo roto por (caja, troncal): agrupa los hilos cortados de ese par.
        $grupos = [];
        foreach ($cortes as $c) {
            $h = $hilos[$c->fiber_id] ?? null;
            if (! $h || ! $h->fiber_id) {
                continue;
            }
            $g = &$grupos[$c->layer_id . ':' . $h->fiber_id];
            $g ??= ['caja_id' => (int) $c->layer_id, 'cable_id' => (int) $h->fiber_id, 'hilos' => []];
            $g['hilos'][] = ['buffer' => $h->buffer, 'numero' => (int) $h->number, 'color' => $h->color];
            unset($g);
        }

        $salida = [];
        foreach ($grupos as $g) {
            $caja = $capas[$g['caja_id']] ?? null;
            $cable = $capas[$g['cable_id']] ?? null;
            $punto = $caja ? self::punto($caja) : null;
            if (! $punto) {
                continue;
            }
            $salida[] = [
                'caja_id' => $g['caja_id'],
                'caja' => $caja->text ?: $caja->label,
                'cable_id' => $g['cable_id'],
                'cable' => $cable->text ?? null,
                'punto' => $punto,
                'tramo' => $cable ? self::tramoCercano(self::puntos($cable->coords), $punto) : null,
                'hilos' => $g['hilos'],
            ];
        }

        return response()->json(['cortes' => $salida]);
    }

    private static function punto(object $capa): ?array
    {
        if (is_numeric($capa->lat) && is_numeric($capa->lng)) {
            return [(float) $capa->lat, (float) $capa->lng];
        }
        $c = is_string($capa->coords) ? json_decode($capa->coords, true) : $capa->coords;
        $lat = $c['lat'] ?? $c[0] ?? null;
        $lng = $c['lng'] ?? $c[1] ?? null;

        return is_numeric($lat) && is_numeric($lng) ? [(float) $lat, (float) $lng] : null;
    }

    private static function puntos($coords): array
    {
        $coords = is_string($coords) ? json_decode($coords, true) : $coords;
        $pts = [];
        foreach (is_array($coords) ? $coords : [] as $c) {
            $lat = $c['lat'] ?? $c[0] ?? null;
            $lng = $c['lng'] ?? $c[1] ?? null;
            if (is_numeric($lat) && is_numeric($lng)) {
                $pts[] = [(float) $lat, (float) $lng];
            }
        }

        return $pts;
    }

    /** Segmento de la troncal más cercano al punto de la caja: ese es el tramo que se dibuja roto. */
    public static function tramoCercano(array $pts, array $p): ?array
    {
        $mejor = null;
        $dMin = INF;
        for ($i = 0; $i < count($pts) - 1; $i++) {
            [$a, $b] = [$pts[$i], $pts[$i + 1]];
            $dx = $b[0] - $a[0];
            $dy = $b[1] - $a[1];
            $len2 = $dx * $dx + $dy * $dy;
            $t = $len2 > 0 ? max(0, min(1, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $len2)) : 0;
            $d = ($a[0] + $t * $dx - $p[0]) ** 2 + ($a[1] + $t * $dy - $p[1]) ** 2;
            if ($d < $dMin) {
                $dMin = $d;
                $mejor = [$a, $b];
            }
        }

        return $mejor;
    }
}
