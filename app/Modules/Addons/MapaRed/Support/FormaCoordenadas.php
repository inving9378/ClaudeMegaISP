<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #2239 — regla común de la forma de `coords` según el tipo del elemento (mapared_layers).
 *
 * marker   = objeto {lat, lng}
 * polyline = lista de 2 o más puntos
 * polygon  = lista no vacía de puntos o de anillos (se guardan planos y anidados)
 *
 * `dialog = route` solo admite `polyline`. Cualquier otro `type` no se revisa.
 * Los números pueden llegar como texto (la ficha de cliente los toma de `geodata`).
 */
class FormaCoordenadas
{
    /** Mensaje en español si la forma no corresponde; null si es válida. */
    public static function error(?string $type, ?string $dialog, mixed $coords): ?string
    {
        if ($dialog === 'route' && $type !== 'polyline') {
            return 'Un cable (ruta) solo puede guardarse como línea.';
        }

        return match ($type) {
            'marker' => self::esPunto($coords)
                ? null
                : 'La ubicación del punto no es válida: se esperan una latitud (-90 a 90) y una longitud (-180 a 180).',
            'polyline' => self::esLinea($coords)
                ? null
                : 'El trazo de la línea no es válido: se necesitan al menos 2 puntos con latitud y longitud válidas.',
            'polygon' => self::esArea($coords)
                ? null
                : 'El contorno del área no es válido: se necesita una lista de puntos con latitud y longitud válidas.',
            default => null,
        };
    }

    public static function esPunto(mixed $punto): bool
    {
        return is_array($punto)
            && self::enRango($punto['lat'] ?? null, 90)
            && self::enRango($punto['lng'] ?? null, 180);
    }

    private static function esLinea(mixed $coords): bool
    {
        if (! is_array($coords) || ! array_is_list($coords) || count($coords) < 2) {
            return false;
        }
        foreach ($coords as $punto) {
            if (! self::esPunto($punto)) {
                return false;
            }
        }

        return true;
    }

    private static function esArea(mixed $coords): bool
    {
        if (! is_array($coords) || ! array_is_list($coords) || $coords === []) {
            return false;
        }
        foreach ($coords as $parte) {
            if (! self::esPunto($parte) && ! self::esArea($parte)) {
                return false;
            }
        }

        return true;
    }

    private static function enRango(mixed $valor, int $limite): bool
    {
        return is_numeric($valor) && abs((float) $valor) <= $limite;
    }
}
