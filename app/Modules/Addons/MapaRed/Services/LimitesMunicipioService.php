<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #3196 — límites de municipios del INEGI: convierte el GeoJSON de la fuente en filas simplificadas
 * y entrega solo lo que cae en la vista del mapa.
 */
class LimitesMunicipioService
{
    public const TABLA = 'mapared_limites_municipio';
    public const CORTE = 'dic 2025';
    public const FUENTE = 'Fuente: INEGI, Marco Geoestadístico (dic 2025), geometría simplificada';
    public const TOPE = 300;
    public const ZOOM_DETALLE = 11;

    // Tolerancias en grados: ~20 m de cerca y ~500 m de lejos.
    private const TOLERANCIA_CERCA = 0.0002;
    private const TOLERANCIA_LEJOS = 0.005;

    /** Municipios que tocan la vista, con la geometría que corresponde al acercamiento. */
    public function enVista(float $sur, float $oeste, float $norte, float $este, int $zoom): array
    {
        $columna = $zoom >= self::ZOOM_DETALLE ? 'geom_cerca' : 'geom_lejos';
        $filas = DB::table(self::TABLA)
            ->where('min_lat', '<=', $norte)->where('max_lat', '>=', $sur)
            ->where('min_lng', '<=', $este)->where('max_lng', '>=', $oeste)
            ->orderByRaw('(max_lat - min_lat) * (max_lng - min_lng) DESC')
            ->limit(self::TOPE + 1)
            ->get(['cvegeo', 'nombre', 'municipality_id', "{$columna} as geom"]);

        return [
            'type' => 'FeatureCollection',
            'fuente' => self::FUENTE,
            'hay_datos' => $filas->isNotEmpty() || DB::table(self::TABLA)->exists(),
            'truncado' => $filas->count() > self::TOPE,
            'features' => $filas->take(self::TOPE)->map(fn ($f) => [
                'type' => 'Feature',
                'properties' => ['cvegeo' => $f->cvegeo, 'nombre' => $f->nombre, 'municipality_id' => $f->municipality_id],
                'geometry' => ['type' => 'MultiPolygon', 'coordinates' => json_decode($f->geom, true)],
            ])->values()->all(),
        ];
    }

    /** Fila a guardar a partir de un Feature GeoJSON (lng/lat), o null si no trae clave o geometría. */
    public function fila(array $feature): ?array
    {
        $p = $feature['properties'] ?? [];
        $cvegeo = (string) ($p['cvegeo'] ?? (($p['cve_ent'] ?? '').($p['cve_mun'] ?? '')));
        $nombre = trim((string) ($p['nomgeo'] ?? $p['nombre'] ?? ''));
        $g = $feature['geometry'] ?? [];
        $poligonos = match ($g['type'] ?? null) {
            'Polygon' => [$g['coordinates'] ?? []],
            'MultiPolygon' => $g['coordinates'] ?? [],
            default => [],
        };
        if (! preg_match('/^\d{5}$/', $cvegeo) || $nombre === '' || ! $poligonos) {
            return null;
        }

        $lats = $lngs = [];
        foreach ($poligonos as $poligono) {
            foreach ($poligono[0] ?? [] as [$lng, $lat]) {
                $lngs[] = $lng;
                $lats[] = $lat;
            }
        }
        // Fuera de estos rangos la fuente no vendría en grados (lon/lat).
        if (! $lats || min($lats) < -90 || max($lats) > 90 || min($lngs) < -180 || max($lngs) > 180) {
            return null;
        }

        return [
            'cvegeo' => $cvegeo,
            'cve_ent' => substr($cvegeo, 0, 2),
            'nombre' => mb_substr($nombre, 0, 150),
            'geom_cerca' => json_encode($this->simplificar($poligonos, self::TOLERANCIA_CERCA)),
            'geom_lejos' => json_encode($this->simplificar($poligonos, self::TOLERANCIA_LEJOS)),
            'min_lat' => round(min($lats), 6),
            'max_lat' => round(max($lats), 6),
            'min_lng' => round(min($lngs), 6),
            'max_lng' => round(max($lngs), 6),
            'corte' => self::CORTE,
        ];
    }

    /** cvegeo => municipality_id, cruzando estado y nombre UNA sola vez al importar (sin coincidencia = null). */
    public function cruceCatalogo(array $filas, array $nombresEstado): array
    {
        $norm = fn (string $s) => trim(preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($s))));
        $catalogo = [];
        $municipios = DB::table('municipalities as m')->join('states as s', 's.id', '=', 'm.state_id')
            ->get(['m.id', 'm.name', 's.name as estado']);
        foreach ($municipios as $m) {
            $catalogo[$norm($m->estado).'|'.$norm($m->name)] = $m->id;
        }

        $cruce = [];
        foreach ($filas as $f) {
            $estado = $nombresEstado[$f['cve_ent']] ?? null;
            $cruce[$f['cvegeo']] = $estado ? ($catalogo[$norm($estado).'|'.$norm($f['nombre'])] ?? null) : null;
        }

        return $cruce;
    }

    private function simplificar(array $poligonos, float $tolerancia): array
    {
        return array_map(fn (array $poligono) => array_map(function (array $anillo) use ($tolerancia) {
            $corto = $this->douglasPeucker($anillo, $tolerancia);
            // Un anillo necesita 4 puntos; si la tolerancia se lo come, se queda el original.
            $corto = count($corto) >= 4 ? $corto : $anillo;

            return array_map(fn ($p) => [round($p[0], 5), round($p[1], 5)], $corto);
        }, $poligono), $poligonos);
    }

    private function douglasPeucker(array $puntos, float $tolerancia): array
    {
        $n = count($puntos);
        if ($n < 5) {
            return $puntos;
        }
        $quedan = [0 => true, $n - 1 => true];
        $pila = [[0, $n - 1]];
        while ($pila) {
            [$a, $b] = array_pop($pila);
            [$ax, $ay] = $puntos[$a];
            $dx = $puntos[$b][0] - $ax;
            $dy = $puntos[$b][1] - $ay;
            $largo = $dx * $dx + $dy * $dy;
            $max = 0.0;
            $lejano = null;
            for ($i = $a + 1; $i < $b; $i++) {
                $px = $puntos[$i][0] - $ax;
                $py = $puntos[$i][1] - $ay;
                // Anillo cerrado: inicio y fin coinciden, se mide la distancia al punto.
                $t = $largo > 0 ? max(0, min(1, ($px * $dx + $py * $dy) / $largo)) : 0;
                $d = ($px - $t * $dx) ** 2 + ($py - $t * $dy) ** 2;
                if ($d > $max) {
                    $max = $d;
                    $lejano = $i;
                }
            }
            if ($lejano !== null && $max > $tolerancia ** 2) {
                $quedan[$lejano] = true;
                $pila[] = [$a, $lejano];
                $pila[] = [$lejano, $b];
            }
        }
        ksort($quedan);

        return array_map(fn ($i) => $puntos[$i], array_keys($quedan));
    }
}
