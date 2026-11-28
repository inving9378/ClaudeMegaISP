<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #1987 — ruta de cable ajustada a mano (dobleces arrastrables a 90°). Solo servidor (su espejo JS se retiró en #2088).
 * Los tramos «fuera de rejilla» son los interiores (no el primero ni el último, que salen del equipo)
 * cuyo punto medio no cae sobre ninguna rejilla (con medio ancho de tolerancia).
 */
class RutaManual
{
    /** Válida si hay ≥2 puntos, todos los tramos son rectos y no degenerados. */
    public static function valida(array $puntos): bool
    {
        if (count($puntos) < 2) {
            return false;
        }
        foreach ($puntos as $i => $p) {
            if ($i && $p['x'] !== $puntos[$i - 1]['x'] && $p['y'] !== $puntos[$i - 1]['y']) {
                return false;
            }
        }

        return true;
    }

    /** Cuántos tramos interiores de la ruta quedan fuera de las rejillas ({id, puntos|tramos, ancho_cm}). */
    public static function tramosFuera(array $puntos, array $rejillas): int
    {
        $bandas = [];
        foreach ($rejillas as $r) {
            foreach (RutaRejilla::tramosDe($r) as $t) {
                $bandas[] = [$t, max(1, intdiv((int) ($r['ancho_cm'] ?? 12), 2))];
            }
        }
        $n = count($puntos) - 1;
        $fuera = 0;
        for ($i = 1; $i < $n - 1; $i++) {
            $m = ['x' => ($puntos[$i]['x'] + $puntos[$i + 1]['x']) / 2, 'y' => ($puntos[$i]['y'] + $puntos[$i + 1]['y']) / 2];
            $dentro = false;
            foreach ($bandas as [$t, $tol]) {
                if ($m['x'] >= min($t['a']['x'], $t['b']['x']) - $tol && $m['x'] <= max($t['a']['x'], $t['b']['x']) + $tol
                    && $m['y'] >= min($t['a']['y'], $t['b']['y']) - $tol && $m['y'] <= max($t['a']['y'], $t['b']['y']) + $tol) {
                    $dentro = true;
                    break;
                }
            }
            $fuera += $dentro ? 0 : 1;
        }

        return $fuera;
    }
}
