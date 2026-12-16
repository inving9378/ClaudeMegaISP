<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\Cache;

/**
 * M2 F3a (item #1547): caché por celda del mapa. Clave = prefijo + versión global + zoom + celda (x,y),
 * con la misma cuadrícula que MapaRedProyectRepository::getNodesByBbox (lado = 360 / 2^(zoom+2) grados,
 * x = FLOOR(lng/lado), y = FLOOR(lat/lado)). Se invalida subiendo la versión (las claves viejas
 * expiran solas por TTL). Lo usa ProyectsController::zona (#1548).
 */
class MapaRedZonaCache
{
    public const PREFIX = 'mapared:zona';
    public const VERSION_KEY = 'mapared:zona:version';
    public const TTL = 300; // mismo TTL que NODES_CACHE_TTL (#2900)

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function celdaDe(float $lat, float $lng, int $zoom): array
    {
        $lado = 360 / (2 ** ($zoom + 2));
        return [(int) floor($lng / $lado), (int) floor($lat / $lado)];
    }

    public static function key(int $zoom, int $x, int $y): string
    {
        return self::PREFIX . ':v' . self::version() . ":z{$zoom}:{$x},{$y}";
    }

    public static function remember(int $zoom, int $x, int $y, callable $calcular)
    {
        return Cache::remember(self::key($zoom, $x, $y), self::TTL, $calcular);
    }

    /** Respuesta completa de una zona: clave por celda SO del bbox + hash exacto del bbox (los topes/truncado dependen de él). */
    public static function rememberZona(float $south, float $west, float $north, float $east, int $zoom, callable $calcular)
    {
        [$x, $y] = self::celdaDe($south, $west, $zoom);
        $h = md5(implode('|', [$south, $west, $north, $east]));
        return Cache::remember(self::key($zoom, $x, $y) . ":$h", self::TTL, $calcular);
    }

    public static function invalidate(): void
    {
        Cache::add(self::VERSION_KEY, 1, 86400 * 30);
        Cache::increment(self::VERSION_KEY);
    }
}
