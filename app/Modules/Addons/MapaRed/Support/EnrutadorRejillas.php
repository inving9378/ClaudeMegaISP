<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #1398 (M-S2) — enrutado de un cable por las rejillas de un site. Lógica pura (sin Laravel ni BD).
 *
 * Grafo: los vértices de cada rejilla, los cruces entre tramos y los puntos donde el cable entra y
 * sale (la proyección más cercana de cada extremo sobre alguna rejilla). El cable baja del puerto,
 * corre hasta la rejilla más cercana, la recorre por el camino más corto y baja al destino.
 * Sin rejilla que sirva devuelve null y quien llama cae al trazado de siempre.
 *
 * Rejilla: ['id' => int, 'puntos' => [['x'=>int,'y'=>int], ...]] con tramos horizontales o verticales
 * (los diagonales se ignoran). Punto: ['x'=>int,'y'=>int].
 */
final class EnrutadorRejillas
{
    /**
     * @param  array<int, array>  $rejillas
     * @return array{rejillas: array<int,int>, puntos: array<int,array{x:int,y:int}>, largo_px: int}|null
     */
    public static function ruta(array $desde, array $hasta, array $rejillas): ?array
    {
        $tramos = self::tramos($rejillas);
        if ($tramos === []) {
            return null;
        }
        $entrada = self::proyectar($desde, $tramos);
        $salida = self::proyectar($hasta, $tramos);

        // Puntos extra sobre los tramos: cruces y los dos puntos de entrada/salida.
        $extra = [$entrada, $salida];
        foreach ($tramos as $i => $a) {
            foreach ($tramos as $j => $b) {
                if ($j > $i && ($c = self::cruce($a, $b)) !== null) {
                    $extra[] = $c;
                }
            }
        }

        // Aristas: en cada tramo, los nodos que caen sobre él, ordenados, unidos de dos en dos.
        $aristas = [];
        $clave = fn (array $p) => $p['x'] . ',' . $p['y'];
        foreach ($tramos as $t) {
            $nodos = [$clave($t['a']) => $t['a'], $clave($t['b']) => $t['b']];
            foreach ($extra as $p) {
                if (self::sobre($p, $t)) {
                    $nodos[$clave($p)] = $p;
                }
            }
            $nodos = array_values($nodos);
            usort($nodos, fn ($p, $q) => [$p['x'], $p['y']] <=> [$q['x'], $q['y']]);
            for ($k = 0; $k + 1 < count($nodos); $k++) {
                $l = abs($nodos[$k]['x'] - $nodos[$k + 1]['x']) + abs($nodos[$k]['y'] - $nodos[$k + 1]['y']);
                $aristas[$clave($nodos[$k])][] = ['a' => $nodos[$k + 1], 'l' => $l, 'rid' => $t['rid']];
                $aristas[$clave($nodos[$k + 1])][] = ['a' => $nodos[$k], 'l' => $l, 'rid' => $t['rid']];
            }
        }

        // Dijkstra (grafo chico: una rejilla de site tiene decenas de nodos).
        $ini = $clave($entrada);
        $fin = $clave($salida);
        $dist = [$ini => 0];
        $prev = [];
        $pend = [$ini => $entrada];
        $hecho = [];
        while ($pend) {
            $k = null;
            $mejor = PHP_INT_MAX;
            foreach ($pend as $kk => $_) {
                if ($dist[$kk] < $mejor) {
                    $mejor = $dist[$kk];
                    $k = $kk;
                }
            }
            $nodo = $pend[$k];
            unset($pend[$k]);
            $hecho[$k] = true;
            if ($k === $fin) {
                break;
            }
            foreach ($aristas[$k] ?? [] as $ar) {
                $kn = $clave($ar['a']);
                if (isset($hecho[$kn])) {
                    continue;
                }
                $d = $dist[$k] + $ar['l'];
                if (! isset($dist[$kn]) || $d < $dist[$kn]) {
                    $dist[$kn] = $d;
                    $prev[$kn] = [$k, $nodo, $ar['rid']];
                    $pend[$kn] = $ar['a'];
                }
            }
        }
        if (! isset($dist[$fin])) {
            return null; // rejillas sin conexión entre sí: no sirven para este cable
        }

        // Reconstruye el camino por la rejilla.
        $camino = [$salida];
        $ids = [];
        for ($k = $fin; $k !== $ini; $k = $prev[$k][0]) {
            $camino[] = $prev[$k][1];
            $ids[] = $prev[$k][2];
        }
        $camino = array_reverse($camino);
        $ids = array_values(array_unique(array_reverse($ids)));

        $puntos = array_merge([$desde], self::codo($desde, $entrada), $camino, self::codo($salida, $hasta), [$hasta]);
        $puntos = self::limpiar($puntos);
        $largo = 0;
        for ($i = 1; $i < count($puntos); $i++) {
            $largo += abs($puntos[$i]['x'] - $puntos[$i - 1]['x']) + abs($puntos[$i]['y'] - $puntos[$i - 1]['y']);
        }

        return ['rejillas' => $ids, 'puntos' => $puntos, 'largo_px' => $largo];
    }

    /** Largo (px, a lo largo del trazo) de una rejilla. */
    public static function largo(array $puntos): int
    {
        $l = 0;
        for ($i = 1; $i < count($puntos); $i++) {
            $l += abs($puntos[$i]['x'] - $puntos[$i - 1]['x']) + abs($puntos[$i]['y'] - $puntos[$i - 1]['y']);
        }

        return $l;
    }

    /** ¿Todos los tramos son horizontales o verticales? */
    public static function esOrtogonal(array $puntos): bool
    {
        for ($i = 1; $i < count($puntos); $i++) {
            if ($puntos[$i]['x'] !== $puntos[$i - 1]['x'] && $puntos[$i]['y'] !== $puntos[$i - 1]['y']) {
                return false;
            }
        }

        return true;
    }

    private static function tramos(array $rejillas): array
    {
        $t = [];
        foreach ($rejillas as $r) {
            $p = array_values($r['puntos'] ?? []);
            for ($i = 1; $i < count($p); $i++) {
                $a = ['x' => (int) $p[$i - 1]['x'], 'y' => (int) $p[$i - 1]['y']];
                $b = ['x' => (int) $p[$i]['x'], 'y' => (int) $p[$i]['y']];
                if (($a['x'] === $b['x']) !== ($a['y'] === $b['y'])) { // ortogonal y no degenerado
                    $t[] = ['rid' => (int) $r['id'], 'a' => $a, 'b' => $b];
                }
            }
        }

        return $t;
    }

    private static function sobre(array $p, array $t): bool
    {
        return $p['x'] >= min($t['a']['x'], $t['b']['x']) && $p['x'] <= max($t['a']['x'], $t['b']['x'])
            && $p['y'] >= min($t['a']['y'], $t['b']['y']) && $p['y'] <= max($t['a']['y'], $t['b']['y']);
    }

    /** Punto del tramo más cercano (Manhattan) a $p, entre todos los tramos. */
    private static function proyectar(array $p, array $tramos): array
    {
        $mejor = null;
        $dm = PHP_INT_MAX;
        foreach ($tramos as $t) {
            $q = [
                'x' => max(min($t['a']['x'], $t['b']['x']), min(max($t['a']['x'], $t['b']['x']), (int) $p['x'])),
                'y' => max(min($t['a']['y'], $t['b']['y']), min(max($t['a']['y'], $t['b']['y']), (int) $p['y'])),
            ];
            $d = abs($q['x'] - $p['x']) + abs($q['y'] - $p['y']);
            if ($d < $dm) {
                $dm = $d;
                $mejor = $q;
            }
        }

        return $mejor;
    }

    private static function cruce(array $a, array $b): ?array
    {
        $aH = $a['a']['y'] === $a['b']['y'];
        $bH = $b['a']['y'] === $b['b']['y'];
        if ($aH === $bH) {
            return null;
        }
        [$h, $v] = $aH ? [$a, $b] : [$b, $a];
        $p = ['x' => $v['a']['x'], 'y' => $h['a']['y']];

        return self::sobre($p, $h) && self::sobre($p, $v) ? $p : null;
    }

    /** Codo del puerto a la rejilla: baja primero (sale por debajo del puerto) y luego corre. */
    private static function codo(array $de, array $a): array
    {
        return [['x' => (int) $de['x'], 'y' => (int) $a['y']]];
    }

    /** Quita puntos repetidos y los intermedios alineados. */
    private static function limpiar(array $p): array
    {
        $sin = [];
        foreach ($p as $q) {
            $q = ['x' => (int) $q['x'], 'y' => (int) $q['y']];
            if ($sin && $sin[count($sin) - 1] === $q) {
                continue;
            }
            $sin[] = $q;
        }
        $out = [];
        foreach ($sin as $i => $q) {
            if ($i > 0 && $i < count($sin) - 1) {
                $a = $sin[$i - 1];
                $b = $sin[$i + 1];
                if (($a['x'] === $q['x'] && $q['x'] === $b['x']) || ($a['y'] === $q['y'] && $q['y'] === $b['y'])) {
                    continue;
                }
            }
            $out[] = $q;
        }

        return $out;
    }
}
