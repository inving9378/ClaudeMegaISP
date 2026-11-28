<?php

namespace App\Modules\Addons\MapaRed\Support;

use Illuminate\Support\Collection;

/**
 * #2050 — estructura ligera del site (lo que se dibuja al entrar a «Dispositivos y conexiones»): los mismos
 * objetos de la carga de siempre sin las columnas que el lienzo no usa y empaquetados en tablas (nombres de
 * campo una sola vez; lo que es igual en todas las filas, una sola vez). La pantalla las vuelve a armar
 * (helper/estructuraSite.js). La respuesta normal y la de `ligero` no cambian.
 */
class EstructuraSite
{
    /** Geometría, texto libre y bitácora de puertos e hilos: el lienzo no los dibuja. */
    public const FUERA_PUNTO = [
        'lat', 'lng', 'geom_json', 'bbox_min_lat', 'bbox_max_lat', 'bbox_min_lng', 'bbox_max_lng',
        'empresa_id', 'origen_legacy_id', 'created_at', 'updated_at',
    ];

    /** Trazo en el mapa de cada troncal: el lienzo del site no lo usa. */
    public const FUERA_RUTA = [
        'coords', 'geom_json', 'properties', 'bbox_min_lat', 'bbox_max_lat', 'bbox_min_lng', 'bbox_max_lng',
        'empresa_id', 'origen_legacy_id', 'created_at', 'updated_at',
    ];

    public static function equipos(Collection $devices): Collection
    {
        return $devices->map(function ($device) {
            $puertos = $device->ports->map(fn ($p) => array_diff_key($p->toArray(), array_flip([...self::FUERA_PUNTO, 'data'])));
            $equipo = $device->withoutRelations()->toArray();

            return [...$equipo, 'ports' => self::tabla($puertos->all())];
        });
    }

    public static function rutas(Collection $routes): Collection
    {
        return $routes->map(function (array $ruta) {
            $ruta = array_diff_key($ruta, array_flip(self::FUERA_RUTA));
            $ruta['fibers'] = self::tabla(array_map(
                fn ($f) => array_diff_key(is_array($f) ? $f : $f->toArray(), array_flip(self::FUERA_PUNTO)),
                $ruta['fibers'] ?? []
            ));

            return $ruta;
        });
    }

    /**
     * Lista de objetos → { tabla, comun, campos, filas }. Sin pérdida: al desarmarla salen los mismos
     * campos con los mismos valores. `comun` solo lleva valores simples que se repiten en todas las filas.
     */
    public static function tabla(array $filas): array
    {
        $filas = array_values(array_map(fn ($f) => (array) $f, $filas));
        $campos = [];
        foreach ($filas as $f) {
            $campos += array_flip(array_keys($f));
        }
        $comun = [];
        $varian = [];
        foreach (array_keys($campos) as $campo) {
            $primero = $filas[0][$campo] ?? null;
            $igual = is_scalar($primero) || $primero === null;
            for ($i = 1; $igual && $i < count($filas); $i++) {
                $igual = ($filas[$i][$campo] ?? null) === $primero;
            }
            if ($igual) {
                $comun[$campo] = $primero;
            } else {
                $varian[] = $campo;
            }
        }

        return [
            'tabla' => count($filas),
            'comun' => (object) $comun,
            'campos' => $varian,
            'filas' => array_map(fn ($f) => array_map(fn ($c) => $f[$c] ?? null, $varian), $filas),
        ];
    }
}
