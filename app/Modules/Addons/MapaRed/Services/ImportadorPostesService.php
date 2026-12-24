<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Repositories\MapaRedProyectRepository;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * #3174 — carga del levantamiento de postes (KMZ, KML, Excel o CSV). Cada punto del archivo es un poste;
 * líneas y polígonos se omiten. Los parsers y la escritura son los del importador del mapa; aquí solo se
 * agrega el lote (`data.importacion_lote`), que es lo que permite revertir.
 */
class ImportadorPostesService
{
    public const EXTENSIONES = ['kmz', 'kml', 'xlsx', 'xls', 'csv'];

    /** Dos postes a menos de esta distancia son el mismo, tengan o no el mismo nombre. */
    private const RADIO_MISMO_POSTE_METROS = 2.0;

    public function __construct(private ImportadorRedService $importador)
    {
    }

    /**
     * @return array{postes: array<int,array>, omitidos: array<int,array{nombre:string,motivo:string}>}
     */
    public function leer(string $ruta): array
    {
        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        if (! is_file($ruta) || ! in_array($extension, self::EXTENSIONES, true)) {
            throw new \InvalidArgumentException('Se espera un archivo existente '.implode(', ', self::EXTENSIONES).": {$ruta}");
        }

        $omitidos = [];
        if (in_array($extension, ['kmz', 'kml'], true)) {
            $kml = $extension === 'kmz' ? KmlParserService::getKML($ruta) : file_get_contents($ruta);
            if (! $kml) {
                throw new \InvalidArgumentException('No se encontró un KML dentro del archivo.');
            }
            $placemarks = KmlParserService::aplanar(KmlParserService::parseKmlToJson($kml));
            // El parser del mapa descarta los marcadores sin nombre o sin coordenadas: que no se pierdan callados.
            $descartados = preg_match_all('/<Placemark[\s>]/', $kml) - count($placemarks);
            if ($descartados > 0) {
                $omitidos[] = ['nombre' => "{$descartados} marcador(es)", 'motivo' => 'sin nombre o sin coordenadas en el KML'];
            }
        } else {
            $resultado = $extension === 'csv' ? CsvParserService::parsearArchivo($ruta) : $this->leerExcel($ruta);
            if ($resultado['errores']) {
                $filas = implode(', ', array_slice(array_column($resultado['errores'], 'fila'), 0, 20));
                throw new \InvalidArgumentException(count($resultado['errores'])." fila(s) con latitud/longitud inválida (filas {$filas}). No se importa nada.");
            }
            $placemarks = $resultado['placemarks'];
        }

        $postes = [];
        foreach ($placemarks as $p) {
            $nombre = trim((string) ($p['name'] ?? ''));
            if (($p['type'] ?? null) !== 'marker' || empty($p['coords'])) {
                $omitidos[] = ['nombre' => $nombre ?: '(sin nombre)', 'motivo' => 'no es un punto'];
                continue;
            }
            $lat = (float) $p['coords']['lat'];
            $lng = (float) $p['coords']['lng'];
            if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)) {
                $omitidos[] = ['nombre' => $nombre ?: '(sin nombre)', 'motivo' => 'coordenadas fuera de rango'];
                continue;
            }
            $postes[] = [
                'nombre' => $nombre,
                'descripcion' => $p['data']['description'] ?? null,
                'lat' => $lat,
                'lng' => $lng,
                'extra' => array_diff_key($p['extended_data'] ?? [], array_flip(['name', 'description', 'id', 'key', 'coords'])),
            ];
        }

        return ['postes' => $postes, 'omitidos' => $omitidos];
    }

    /**
     * Separa los postes nuevos de los que ya están en el mapa (o repetidos dentro del archivo).
     *
     * @return array{nuevos: array<int,array>, duplicados: int}
     */
    public function separarDuplicados(array $postes): array
    {
        $existentes = [];
        foreach (DB::table('mapared_layers')->where('dialog', 'pole')->pluck('coords') as $json) {
            $c = json_decode($json, true);
            if (isset($c['lat'], $c['lng'])) {
                $existentes[$this->celda((float) $c['lat'], (float) $c['lng'])][] = [(float) $c['lat'], (float) $c['lng']];
            }
        }

        $nuevos = [];
        foreach ($postes as $poste) {
            if ($this->hayCerca($existentes, $poste['lat'], $poste['lng'])) {
                continue;
            }
            $existentes[$this->celda($poste['lat'], $poste['lng'])][] = [$poste['lat'], $poste['lng']];
            $nuevos[] = $poste;
        }

        return ['nuevos' => $nuevos, 'duplicados' => count($postes) - count($nuevos)];
    }

    /** @return array{creados:int, lote:string} */
    public function importar(array $nuevos, int $proyectoId): array
    {
        $lote = 'postes-'.date('Ymd-His').'-'.substr(uniqid(), -4);
        $items = array_map(fn (array $p) => [
            'soportado' => true,
            'forzar_duplicado' => true, // ya se filtraron en separarDuplicados()
            'nombre' => $p['nombre'],
            'descripcion' => $p['descripcion'],
            'geometria' => ['type' => 'marker', 'coords' => ['lat' => $p['lat'], 'lng' => $p['lng']]],
            'tipo' => ['dialog' => 'pole', 'text' => 'Poste', 'icon' => 'mdi-currency-mnt', 'route' => 'poles'],
            'extended_data' => $p['extra'] + ['importacion_lote' => $lote],
        ], $nuevos);

        $reporte = DB::transaction(fn () => $this->importador->confirmar($items, $proyectoId));
        MapaRedProyectRepository::invalidateNodesCache(); // el insert no dispara los eventos del modelo

        return ['creados' => $reporte['creados'], 'lote' => $lote];
    }

    /**
     * Borra los postes de un lote. Se conservan los que ya se usan (ruta, caja, comentario) o se editaron.
     *
     * @return array{borrables: int[], conservados: int[]}
     */
    public function revertir(string $lote, bool $aplicar): array
    {
        return DB::transaction(function () use ($lote, $aplicar) {
            $filas = DB::table('mapared_layers')->where('dialog', 'pole')
                ->where('data->importacion_lote', $lote)
                ->lockForUpdate()->get(['id', 'created_at', 'updated_at']);
            $ids = $filas->pluck('id')->all();

            $usados = $filas->filter(fn ($f) => $f->updated_at !== $f->created_at)->pluck('id')
                ->merge(DB::table('mapared_layers_routes')->whereIn('layer_id', $ids)->pluck('layer_id'))
                ->merge(DB::table('mapared_layers_routes')->whereIn('route_id', $ids)->pluck('route_id'))
                ->merge(DB::table('mapared_layers')->whereIn('service_box_id', $ids)->pluck('service_box_id'))
                ->merge(DB::table('mapared_devices')->whereIn('layer_id', $ids)->pluck('layer_id'))
                ->merge(DB::table('mapared_caja_comentarios')->whereIn('layer_id', $ids)->pluck('layer_id'))
                ->map(fn ($id) => (int) $id)->unique()->all();

            $borrables = array_values(array_diff($ids, $usados));
            if ($aplicar && $borrables) {
                DB::table('mapared_layers')->whereIn('id', $borrables)->delete();
                MapaRedProyectRepository::invalidateNodesCache();
            }

            return ['borrables' => $borrables, 'conservados' => array_values(array_intersect($ids, $usados))];
        });
    }

    /** Excel → CSV temporal, para usar la misma detección de columnas y validación. Solo la primera hoja. */
    private function leerExcel(string $ruta): array
    {
        $filas = Excel::toArray(new \stdClass(), $ruta)[0] ?? [];
        $tmp = tempnam(sys_get_temp_dir(), 'postes');
        try {
            $h = fopen($tmp, 'w');
            foreach ($filas as $fila) {
                fputcsv($h, $fila);
            }
            fclose($h);

            return CsvParserService::parsearArchivo($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    private function celda(float $lat, float $lng): string
    {
        return floor($lat * 10000).':'.floor($lng * 10000); // ~11 m
    }

    private function hayCerca(array $celdas, float $lat, float $lng): bool
    {
        [$i, $j] = [floor($lat * 10000), floor($lng * 10000)];
        foreach ([-1, 0, 1] as $di) {
            foreach ([-1, 0, 1] as $dj) {
                foreach ($celdas[($i + $di).':'.($j + $dj)] ?? [] as [$la, $lo]) {
                    $dy = ($la - $lat) * 111320;
                    $dx = ($lo - $lng) * 111320 * cos(deg2rad($lat));
                    if (hypot($dx, $dy) <= self::RADIO_MISMO_POSTE_METROS) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
