<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use Illuminate\Support\Facades\File;

/**
 * #2791 — «Recalcular distancia de marcadores» en el servidor. Misma regla que el botón de la ruta
 * (mapUtils.js → getMarkerDistanceInRoute): si la caja es un vértice del trazo, la distancia es el largo
 * del trazo desde su primer punto hasta ese vértice, en metros con 2 decimales. Solo escribe
 * `calculate_distance`; nunca `real_distance` ni el Total. Por defecto solo entradas con calculate_distance = 0.
 */
class RecalcularDistanciaEntradasService
{
    private const RADIO_TIERRA_M = 6371008.8; // el de turf

    /** Distancia (m) sobre el trazo desde el primer punto hasta el vértice (lat,lng); null si no es vértice. */
    public function distanciaSobreTrazo(array $coords, float $lat, float $lng): ?float
    {
        $acum = 0.0;
        foreach ($coords as $i => $p) {
            if ($i > 0) {
                $acum += $this->haversine($coords[$i - 1], $p);
            }
            if (abs((float) $p['lat'] - $lat) < 1e-9 && abs((float) $p['lng'] - $lng) < 1e-9) {
                return round($acum, 2);
            }
        }

        return null;
    }

    /**
     * Con tolerancia (m) > 0: si la caja no es vértice, la proyecta al punto más cercano del trazo y, si queda a
     * esa distancia o menos, devuelve el largo hasta ese punto (como nearestPointOnLine de turf). Sin tolerancia = el botón.
     */
    public function distanciaConTolerancia(array $coords, float $lat, float $lng, float $tolM): ?float
    {
        $exacta = $this->distanciaSobreTrazo($coords, $lat, $lng);
        if ($exacta !== null || $tolM <= 0) {
            return $exacta;
        }
        $mejor = null;
        $acum = 0.0;
        $kx = cos(deg2rad($lat)) * 111195.0;
        for ($i = 1; $i < count($coords); $i++) {
            $a = $coords[$i - 1];
            $b = $coords[$i];
            $largo = $this->haversine($a, $b);
            $ax = ((float) $a['lng'] - $lng) * $kx;
            $ay = ((float) $a['lat'] - $lat) * 111195.0;
            $bx = ((float) $b['lng'] - $lng) * $kx;
            $by = ((float) $b['lat'] - $lat) * 111195.0;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $l2 = $dx * $dx + $dy * $dy;
            $t = $l2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $l2)) : 0.0;
            $dist = hypot($ax + $t * $dx, $ay + $t * $dy);
            if ($dist <= $tolM && ($mejor === null || $dist < $mejor[0])) {
                $mejor = [$dist, $acum + $t * $largo];
            }
            $acum += $largo;
        }

        return $mejor ? round($mejor[1], 2) : null;
    }

    private function haversine(array $a, array $b): float
    {
        $f1 = deg2rad((float) $a['lat']);
        $f2 = deg2rad((float) $b['lat']);
        $dl = deg2rad((float) $b['lng'] - (float) $a['lng']);
        $h = sin(($f2 - $f1) / 2) ** 2 + cos($f1) * cos($f2) * sin($dl / 2) ** 2;

        return 2 * self::RADIO_TIERRA_M * asin(min(1, sqrt($h)));
    }

    /**
     * @return array{filas: array, llenaria: int, no_pudo: array<string,int>, sin_cambio: int}
     */
    public function propuesta(bool $todas = false, ?int $ruta = null, float $toleranciaM = 0): array
    {
        $q = MapaRedLayerRoute::query()->orderBy('id');
        if ($ruta) {
            $q->where('route_id', $ruta);
        }
        if (! $todas) {
            $q->where('calculate_distance', 0);
        }
        $filas = [];
        $noPudo = [];
        $sinCambio = 0;
        $rutas = [];
        foreach ($q->get() as $e) {
            $r = $rutas[$e->route_id] ??= MapaRedLayer::find($e->route_id);
            $caja = MapaRedLayer::find($e->layer_id);
            $motivo = null;
            $d = null;
            if (! $r || ! $caja) {
                $motivo = 'la ruta o la caja ya no existe';
            } elseif (! is_array($r->coords) || count($r->coords) < 2) {
                $motivo = 'la ruta no tiene geometría';
            } elseif (! is_array($caja->coords) || ! isset($caja->coords['lat'], $caja->coords['lng'])) {
                $motivo = 'la caja no tiene coordenadas';
            } else {
                $d = $this->distanciaConTolerancia($r->coords, (float) $caja->coords['lat'], (float) $caja->coords['lng'], $toleranciaM);
                $motivo = $d === null ? 'la caja no está sobre el trazo'.($toleranciaM > 0 ? " (a más de {$toleranciaM} m)" : '') : null;
            }
            if ($motivo) {
                $noPudo[$motivo] = ($noPudo[$motivo] ?? 0) + 1;

                continue;
            }
            if (abs((float) $e->calculate_distance - $d) < 0.005) {
                $sinCambio++;

                continue;
            }
            $filas[] = ['id' => $e->id, 'route_id' => $e->route_id, 'layer_id' => $e->layer_id, 'antes' => (float) $e->calculate_distance, 'despues' => $d];
        }

        return ['filas' => $filas, 'llenaria' => count($filas), 'no_pudo' => $noPudo, 'sin_cambio' => $sinCambio];
    }

    /** Escribe solo calculate_distance, con respaldo JSON previo. @return array{archivo: ?string, escritas: int} */
    public function aplicar(array $filas): array
    {
        if (! $filas) {
            return ['archivo' => null, 'escritas' => 0];
        }
        $dir = storage_path('app/mapared/respaldos');
        File::ensureDirectoryExists($dir);
        $archivo = $dir.'/distancia-entradas-'.date('Ymd-His').'.json';
        File::put($archivo, json_encode(['tipo' => 'distancia-entradas', 'filas' => array_map(fn ($f) => ['id' => $f['id'], 'calculate_distance' => $f['antes']], $filas)]));
        foreach ($filas as $f) {
            MapaRedLayerRoute::where('id', $f['id'])->update(['calculate_distance' => $f['despues']]);
        }

        return ['archivo' => $archivo, 'escritas' => count($filas)];
    }

    /** @return array{error: ?string, restauradas: int} */
    public function deshacer(string $archivo): array
    {
        if (! File::exists($archivo)) {
            return ['error' => "No existe el respaldo {$archivo}", 'restauradas' => 0];
        }
        $j = json_decode(File::get($archivo), true);
        if (($j['tipo'] ?? null) !== 'distancia-entradas') {
            return ['error' => 'El archivo no es un respaldo de distancia de entradas', 'restauradas' => 0];
        }
        foreach ($j['filas'] as $f) {
            MapaRedLayerRoute::where('id', $f['id'])->update(['calculate_distance' => $f['calculate_distance']]);
        }

        return ['error' => null, 'restauradas' => count($j['filas'])];
    }
}
