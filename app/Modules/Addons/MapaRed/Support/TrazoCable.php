<?php

namespace App\Modules\Addons\MapaRed\Support;

/** #2051 — geometría del trazo de un cable: puntos [lat, lng], posición de una caja a lo largo y recorte por metros. */
class TrazoCable
{
    /** @return array<int,array{0:float,1:float}> */
    public static function puntos(mixed $coords): array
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

    public static function metros(array $a, array $b): float
    {
        $dlat = deg2rad($b[0] - $a[0]);
        $dlng = deg2rad($b[1] - $a[1]);
        $h = sin($dlat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dlng / 2) ** 2;

        return 6371000 * 2 * asin(min(1, sqrt($h)));
    }

    public static function largo(array $pts): float
    {
        $s = 0.0;
        for ($i = 1; $i < count($pts); $i++) {
            $s += self::metros($pts[$i - 1], $pts[$i]);
        }

        return $s;
    }

    /** Metros desde el inicio del trazo hasta el punto del trazo más próximo a la caja (null sin trazo). */
    public static function posicion(array $pts, float $lat, float $lng): ?float
    {
        if (count($pts) < 2) {
            return null;
        }
        $k = cos(deg2rad($lat));
        $mejor = INF;
        $pos = $acum = 0.0;
        for ($i = 1; $i < count($pts); $i++) {
            [$a, $b] = [$pts[$i - 1], $pts[$i]];
            $dy = $b[0] - $a[0];
            $dx = ($b[1] - $a[1]) * $k;
            $l2 = $dx * $dx + $dy * $dy;
            $t = $l2 > 0 ? max(0, min(1, (($lat - $a[0]) * $dy + (($lng - $a[1]) * $k) * $dx) / $l2)) : 0;
            $d = hypot($lat - $a[0] - $t * $dy, ($lng - $a[1]) * $k - $t * $dx);
            $largo = self::metros($a, $b);
            if ($d < $mejor) {
                $mejor = $d;
                $pos = $acum + $t * $largo;
            }
            $acum += $largo;
        }

        return $pos;
    }

    /** Parte del trazo entre dos distancias (null = hasta la punta), con los extremos interpolados. */
    public static function recortar(array $pts, ?float $desde, ?float $hasta): array
    {
        $desde ??= 0.0;
        $hasta ??= INF;
        $out = [];
        $acum = 0.0;
        for ($i = 1; $i < count($pts); $i++) {
            [$a, $b] = [$pts[$i - 1], $pts[$i]];
            $l = self::metros($a, $b);
            $fin = $acum + $l;
            if ($fin >= $desde && $acum <= $hasta) {
                $en = fn (float $m) => $l > 0
                    ? [$a[0] + ($b[0] - $a[0]) * ($m - $acum) / $l, $a[1] + ($b[1] - $a[1]) * ($m - $acum) / $l]
                    : $a;
                $ini = $en(max($desde, $acum));
                if (! $out) {
                    $out[] = $ini;
                }
                $out[] = $en(min($hasta, $fin));
            }
            $acum = $fin;
        }

        return $out;
    }
}

