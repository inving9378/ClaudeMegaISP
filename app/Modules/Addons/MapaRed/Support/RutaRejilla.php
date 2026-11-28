<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #1985 (rejillas 1/3) — ruteo de un cable por las rejillas de un site. Lógica pura (sin Laravel ni BD).
 * Solo servidor: la pantalla de rejillas y el espejo JS de este motor se retiraron en #2088.
 *
 * Rejilla: ['id'=>int, 'tramos'=>[['a'=>{x,y},'b'=>{x,y}],...], 'ancho_cm'=>int]; si no trae `tramos`
 * se usan sus `puntos` (trazo viejo) como tramos encadenados. Los tramos son SIEMPRE horizontales o verticales.
 * Escala: 1 px del lienzo = CM_POR_PX cm (unidad única de la parte 1; la parte 2 la puede cambiar).
 *
 * Camino: equipo → costado del rack más cercano a una rejilla → punto de la rejilla más cercano al equipo
 * → camino más corto por la red de rejillas (vueltas de 90°) → punto de la rejilla más cercano al destino
 * (NO el primer punto donde la rejilla toca el rack) → costado del rack destino → equipo destino.
 * Con varias rejillas gana el par entrada/salida con menos tramo suelto; si empata, el de menor recorrido.
 */
final class RutaRejilla
{
    public const CM_POR_PX = 1;

    public const CARRIL_PX = 2;   // separación entre cables que comparten un tramo de rejilla

    public const CABLE_CM = 2;    // ancho que ocupa un cable: capacidad = ancho_cm / CABLE_CM

    public const SNAP = 5;

    /** Cuántos cables caben a lo ancho de una rejilla. */
    public static function capacidad(int $anchoCm): int
    {
        return max(1, intdiv($anchoCm, self::CABLE_CM));
    }

    /** Largo (cm) de una lista de tramos. */
    public static function largoCm(array $tramos): int
    {
        $l = 0;
        foreach ($tramos as $t) {
            $l += abs($t['b']['x'] - $t['a']['x']) + abs($t['b']['y'] - $t['a']['y']);
        }

        return $l * self::CM_POR_PX;
    }

    /** Tramos de una rejilla: los suyos o, si es vieja, los de su trazo `puntos`. @return array<int,array{a:array,b:array}> */
    public static function tramosDe(array $r): array
    {
        if (! empty($r['tramos'])) {
            return array_map(fn ($t) => ['a' => self::pt($t['a']), 'b' => self::pt($t['b'])], array_values($r['tramos']));
        }
        $p = array_values($r['puntos'] ?? []);
        $out = [];
        for ($i = 1; $i < count($p); $i++) {
            $out[] = ['a' => self::pt($p[$i - 1]), 'b' => self::pt($p[$i])];
        }

        return $out;
    }

    /** Un tramo válido es horizontal o vertical y no degenerado. */
    public static function tramoValido(array $t): bool
    {
        return (($t['a']['x'] === $t['b']['x']) !== ($t['a']['y'] === $t['b']['y']));
    }

    public static function ajustar(int|float $v): int
    {
        return (int) (round($v / self::SNAP) * self::SNAP);
    }

    /**
     * @param  array{desde_rack?:?array,hasta_rack?:?array}  $o  rack = {x,y,w,h} (esquina superior izquierda)
     * @return array{pendiente:bool,aviso:?string,rejillas:int[],puntos:array,punto_entrada:?array,punto_salida:?array,largo_px:int,largo_cm:int,suelto_ini_cm:int,suelto_fin_cm:int}
     */
    public static function ruta(array $desde, array $hasta, array $rejillas, array $o = []): array
    {
        $desde = self::pt($desde);
        $hasta = self::pt($hasta);
        $tramos = self::tramos($rejillas);
        if ($tramos === []) {
            return self::pendiente($desde, $hasta, 'No hay rejillas en el site: el cable queda pendiente de ruta.');
        }
        $qd = self::salidaRack($desde, $o['desde_rack'] ?? null, $tramos);
        $qh = self::salidaRack($hasta, $o['hasta_rack'] ?? null, $tramos);

        $porRejilla = [];
        foreach ($tramos as $t) {
            $porRejilla[$t['rid']][] = $t;
        }
        ksort($porRejilla);
        $ent = [];
        $sal = [];
        foreach ($porRejilla as $rid => $ts) {
            $ent[$rid] = self::proyectar($qd, $ts);
            $sal[$rid] = self::proyectar($qh, $ts);
        }

        // Nodos: extremos de tramo, cruces/toques y los puntos de entrada y salida candidatos.
        $extra = [];
        foreach ($ent as $p) {
            $extra[] = $p['p'];
        }
        foreach ($sal as $p) {
            $extra[] = $p['p'];
        }
        foreach ($tramos as $i => $a) {
            $extra[] = $a['a'];
            $extra[] = $a['b'];
            foreach ($tramos as $j => $b) {
                if ($j > $i && ($c = self::cruce($a, $b)) !== null) {
                    $extra[] = $c;
                }
            }
        }
        $aristas = self::aristas($tramos, $extra);

        $mejor = null;
        foreach ($ent as $rE => $e) {
            [$dist, $prev] = self::dijkstra($aristas, $e['p']);
            foreach ($sal as $rS => $s) {
                $k = self::k($s['p']);
                if (! isset($dist[$k])) {
                    continue;
                }
                $suelto = $e['d'] + $s['d'];
                $cand = [$suelto, $suelto + $dist[$k], $rE, $rS];
                if ($mejor === null || $cand < $mejor['cand']) {
                    $mejor = ['cand' => $cand, 'e' => $e, 's' => $s, 'prev' => $prev];
                }
            }
        }
        if ($mejor === null) {
            return self::pendiente($desde, $hasta, 'Las rejillas no conectan entre sí con este cable: queda pendiente de ruta.');
        }

        $camino = [$mejor['s']['p']];
        $ids = [];
        for ($k = self::k($mejor['s']['p']); $k !== self::k($mejor['e']['p']); $k = $mejor['prev'][$k][0]) {
            $camino[] = $mejor['prev'][$k][1];
            $ids[] = $mejor['prev'][$k][2];
        }
        $camino = array_reverse($camino);
        $ids = array_values(array_unique(array_reverse($ids)));
        if ($ids === []) {
            $ids = [$mejor['cand'][2]];
        }

        $puntos = array_merge([$desde, $qd], [self::codo($qd, $mejor['e'])], $camino, [self::codo($qh, $mejor['s'])], [$qh, $hasta]);

        return self::armar($puntos, $ids, $mejor['e']['p'], $mejor['s']['p'], $mejor['e']['d'] + self::dist($desde, $qd), $mejor['s']['d'] + self::dist($hasta, $qh));
    }

    /**
     * Ruta de varios cables y reparto de carriles: dos cables que comparten un tramo de rejilla corren
     * paralelos (CARRIL_PX de separación) y no se encima ninguno. Determinista (por clave).
     *
     * @param  array<int|string,array{desde:array,hasta:array,desde_rack?:?array,hasta_rack?:?array}>  $cables
     * @return array<int|string,array>
     */
    public static function lote(array $cables, array $rejillas): array
    {
        ksort($cables);
        $rutas = [];
        foreach ($cables as $k => $c) {
            $rutas[$k] = self::ruta($c['desde'], $c['hasta'], $rejillas, ['desde_rack' => $c['desde_rack'] ?? null, 'hasta_rack' => $c['hasta_rack'] ?? null]);
        }
        $tramos = self::tramos($rejillas);
        $usados = []; // 'H:y' | 'V:x' => [[lo, hi, carril], ...]
        foreach ($rutas as $k => &$r) {
            if ($r['pendiente'] || count($r['puntos']) < 4) {
                continue;
            }
            $p = $r['puntos'];
            $n = count($p) - 1;
            $off = array_fill(0, $n, 0);
            $cambio = false;
            for ($i = 1; $i < $n - 1; $i++) { // los segmentos que tocan los extremos no llevan carril
                $a = $p[$i];
                $b = $p[$i + 1];
                $mid = ['x' => ($a['x'] + $b['x']) / 2, 'y' => ($a['y'] + $b['y']) / 2];
                if (! self::enRejilla($mid, $tramos)) {
                    continue;
                }
                $h = $a['y'] === $b['y'];
                $linea = $h ? 'H:' . $a['y'] : 'V:' . $a['x'];
                $lo = $h ? min($a['x'], $b['x']) : min($a['y'], $b['y']);
                $hi = $h ? max($a['x'], $b['x']) : max($a['y'], $b['y']);
                $carril = 0;
                while (self::ocupado($usados[$linea] ?? [], $lo, $hi, $carril)) {
                    $carril++;
                }
                $usados[$linea][] = [$lo, $hi, $carril];
                $off[$i] = ($carril % 2 === 1 ? 1 : -1) * intdiv($carril + 1, 2) * self::CARRIL_PX;
                $cambio = $cambio || $off[$i] !== 0;
            }
            if ($cambio) {
                $r['puntos'] = self::desplazar($p, $off);
                $r['largo_px'] = self::largoPuntos($r['puntos']);
                $r['largo_cm'] = $r['largo_px'] * self::CM_POR_PX;
            }
        }

        return $rutas;
    }

    public static function largoPuntos(array $p): int
    {
        $l = 0;
        for ($i = 1; $i < count($p); $i++) {
            $l += abs($p[$i]['x'] - $p[$i - 1]['x']) + abs($p[$i]['y'] - $p[$i - 1]['y']);
        }

        return $l;
    }

    // ---------------------------------------------------------------------------------------------

    private static function pendiente(array $desde, array $hasta, string $aviso): array
    {
        $puntos = self::limpiar([$desde, ['x' => $desde['x'], 'y' => $hasta['y']], $hasta]);
        $l = self::largoPuntos($puntos);

        return ['pendiente' => true, 'aviso' => $aviso, 'rejillas' => [], 'puntos' => $puntos, 'punto_entrada' => null, 'punto_salida' => null,
            'largo_px' => $l, 'largo_cm' => $l * self::CM_POR_PX, 'suelto_ini_cm' => $l * self::CM_POR_PX, 'suelto_fin_cm' => 0];
    }

    private static function armar(array $puntos, array $ids, array $e, array $s, int $sueltoIni, int $sueltoFin): array
    {
        $puntos = self::limpiar($puntos);
        $l = self::largoPuntos($puntos);

        return ['pendiente' => false, 'aviso' => null, 'rejillas' => $ids, 'puntos' => $puntos, 'punto_entrada' => $e, 'punto_salida' => $s,
            'largo_px' => $l, 'largo_cm' => $l * self::CM_POR_PX, 'suelto_ini_cm' => $sueltoIni * self::CM_POR_PX, 'suelto_fin_cm' => $sueltoFin * self::CM_POR_PX];
    }

    private static function pt(array $p): array
    {
        return ['x' => (int) $p['x'], 'y' => (int) $p['y']];
    }

    private static function k(array $p): string
    {
        return $p['x'] . ',' . $p['y'];
    }

    private static function dist(array $a, array $b): int
    {
        return abs($a['x'] - $b['x']) + abs($a['y'] - $b['y']);
    }

    private static function tramos(array $rejillas): array
    {
        $t = [];
        foreach ($rejillas as $r) {
            foreach (self::tramosDe($r) as $x) {
                if (self::tramoValido($x)) {
                    $t[] = ['rid' => (int) $r['id'], 'a' => $x['a'], 'b' => $x['b']];
                }
            }
        }
        usort($t, fn ($a, $b) => $a['rid'] <=> $b['rid']); // estable: tramos que se encimen resuelven por menor id

        return $t;
    }

    private static function sobre(array $p, array $t): bool
    {
        return $p['x'] >= min($t['a']['x'], $t['b']['x']) && $p['x'] <= max($t['a']['x'], $t['b']['x'])
            && $p['y'] >= min($t['a']['y'], $t['b']['y']) && $p['y'] <= max($t['a']['y'], $t['b']['y']);
    }

    private static function enRejilla(array $p, array $tramos): bool
    {
        foreach ($tramos as $t) {
            if (self::sobre($p, $t)) {
                return true;
            }
        }

        return false;
    }

    /** Punto de $tramos más cercano (Manhattan) a $p: ['p'=>punto,'d'=>distancia,'h'=>tramo horizontal?]. */
    private static function proyectar(array $p, array $tramos): array
    {
        $mejor = null;
        foreach ($tramos as $t) {
            $q = ['x' => max(min($t['a']['x'], $t['b']['x']), min(max($t['a']['x'], $t['b']['x']), $p['x'])),
                'y' => max(min($t['a']['y'], $t['b']['y']), min(max($t['a']['y'], $t['b']['y']), $p['y']))];
            $d = self::dist($p, $q);
            if ($mejor === null || $d < $mejor['d']) {
                $mejor = ['p' => $q, 'd' => $d, 'h' => $t['a']['y'] === $t['b']['y']];
            }
        }

        return $mejor;
    }

    /** Punto del perímetro del rack por donde sale el cable: el más cercano a la rejilla más cercana. */
    private static function salidaRack(array $p, ?array $rack, array $tramos): array
    {
        if (! $rack) {
            return $p;
        }
        $q = self::proyectar($p, $tramos)['p'];
        $x0 = (int) $rack['x'];
        $y0 = (int) $rack['y'];
        $x1 = $x0 + (int) $rack['w'];
        $y1 = $y0 + (int) $rack['h'];
        $c = ['x' => max($x0, min($x1, $q['x'])), 'y' => max($y0, min($y1, $q['y']))];
        if ($c === $q) { // la rejilla pasa por encima del rack: sale por el costado más cercano
            $d = ['izq' => $q['x'] - $x0, 'der' => $x1 - $q['x'], 'arr' => $q['y'] - $y0, 'aba' => $y1 - $q['y']];
            asort($d);
            $c = match (array_key_first($d)) {
                'izq' => ['x' => $x0, 'y' => $q['y']], 'der' => ['x' => $x1, 'y' => $q['y']],
                'arr' => ['x' => $q['x'], 'y' => $y0], default => ['x' => $q['x'], 'y' => $y1],
            };
        }

        return $c;
    }

    private static function cruce(array $a, array $b): ?array
    {
        $aH = $a['a']['y'] === $a['b']['y'];
        if ($aH === ($b['a']['y'] === $b['b']['y'])) {
            return null;
        }
        [$h, $v] = $aH ? [$a, $b] : [$b, $a];
        $p = ['x' => $v['a']['x'], 'y' => $h['a']['y']];

        return self::sobre($p, $h) && self::sobre($p, $v) ? $p : null;
    }

    /** Aristas: en cada tramo, los nodos que caen sobre él, ordenados y unidos de dos en dos. */
    private static function aristas(array $tramos, array $extra): array
    {
        $aristas = [];
        foreach ($tramos as $t) {
            $nodos = [];
            foreach ($extra as $p) {
                if (self::sobre($p, $t)) {
                    $nodos[self::k($p)] = $p;
                }
            }
            $nodos = array_values($nodos);
            usort($nodos, fn ($p, $q) => [$p['x'], $p['y']] <=> [$q['x'], $q['y']]);
            for ($i = 0; $i + 1 < count($nodos); $i++) {
                $l = self::dist($nodos[$i], $nodos[$i + 1]);
                $aristas[self::k($nodos[$i])][] = ['a' => $nodos[$i + 1], 'l' => $l, 'rid' => $t['rid']];
                $aristas[self::k($nodos[$i + 1])][] = ['a' => $nodos[$i], 'l' => $l, 'rid' => $t['rid']];
            }
        }

        return $aristas;
    }

    /** @return array{0:array<string,int>,1:array<string,array>} distancias y predecesores desde $ini */
    private static function dijkstra(array $aristas, array $ini): array
    {
        $k0 = self::k($ini);
        $dist = [$k0 => 0];
        $prev = [];
        $pend = [$k0 => $ini];
        $hecho = [];
        while ($pend) {
            $k = null;
            $m = PHP_INT_MAX;
            foreach ($pend as $kk => $_) {
                if ($dist[$kk] < $m || ($dist[$kk] === $m && $kk < $k)) {
                    $m = $dist[$kk];
                    $k = $kk;
                }
            }
            $nodo = $pend[$k];
            unset($pend[$k]);
            $hecho[$k] = true;
            foreach ($aristas[$k] ?? [] as $ar) {
                $kn = self::k($ar['a']);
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

        return [$dist, $prev];
    }

    /** Codo del equipo (o del costado del rack) a la rejilla: baja o cruza primero y corre por la rejilla. */
    private static function codo(array $de, array $e): array
    {
        return $e['h'] ? ['x' => $de['x'], 'y' => $e['p']['y']] : ['x' => $e['p']['x'], 'y' => $de['y']];
    }

    private static function limpiar(array $p): array
    {
        $sin = [];
        foreach ($p as $q) {
            $q = self::pt($q);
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

    private static function ocupado(array $usados, int $lo, int $hi, int $carril): bool
    {
        foreach ($usados as [$l, $h, $c]) {
            if ($c === $carril && $lo < $h && $l < $hi) {
                return true;
            }
        }

        return false;
    }

    /** Corre cada segmento a su carril: el vértice toma la x del vertical y la y del horizontal. */
    private static function desplazar(array $p, array $off): array
    {
        $n = count($p) - 1;
        $h = fn ($i) => $p[$i]['y'] === $p[$i + 1]['y'];
        $out = [$p[0]];
        for ($i = 1; $i < $n; $i++) {
            $a = $i - 1;
            $b = $i;
            if ($h($a) !== $h($b)) {
                [$hh, $vv] = $h($a) ? [$a, $b] : [$b, $a];
                $out[] = ['x' => $p[$vv]['x'] + $off[$vv], 'y' => $p[$hh]['y'] + $off[$hh]];
            } elseif ($h($a)) {
                $out[] = ['x' => $p[$i]['x'], 'y' => $p[$a]['y'] + $off[$a]];
                $out[] = ['x' => $p[$i]['x'], 'y' => $p[$b]['y'] + $off[$b]];
            } else {
                $out[] = ['x' => $p[$a]['x'] + $off[$a], 'y' => $p[$i]['y']];
                $out[] = ['x' => $p[$b]['x'] + $off[$b], 'y' => $p[$i]['y']];
            }
        }
        $out[] = $p[$n];

        return self::limpiar($out);
    }
}
