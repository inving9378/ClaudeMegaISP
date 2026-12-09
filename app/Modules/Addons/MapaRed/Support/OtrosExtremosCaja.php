<?php

namespace App\Modules\Addons\MapaRed\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * #2455 — «Ir al otro extremo»: para cada entrada de una caja (fila de `mapared_layers_routes`), las cajas o sites
 * vecinos sobre el mismo cable.
 *
 * Vecino = la capa más cercana antes y la más cercana después de esta caja a lo largo del trazo del cable (proyección de
 * cada punto sobre la polilínea). Una caja al final del cable tiene un solo vecino; una de paso (sangría) tiene dos.
 * Sin trazo usable o sin ubicación, se dan todas las demás capas del cable. Sin otras capas: lista vacía («sin dato»).
 *
 * Solo lectura y tres consultas, sin importar cuántas entradas tenga la caja.
 */
class OtrosExtremosCaja
{
    /** Diálogos que la pantalla sabe abrir con «Configurar». */
    public const ABRIBLES = ['service_box', 'junction_box', 'site', 'cupboard'];

    private const CAJAS = ['service_box', 'junction_box'];

    /** Metros máximos entre una capa y el trazo del cable para contarla como parte de su recorrido. */
    private const TOLERANCIA_M = 30.0;

    /** @return array<int, array{cable_id:int, destinos:array<int,array>}> por id de entrada */
    public function deCaja(int $layerId): array
    {
        $entradas = DB::table('mapared_layers_routes')->where('layer_id', $layerId)->get(['id', 'route_id']);
        if ($entradas->isEmpty()) {
            return [];
        }
        $cables = $entradas->pluck('route_id')->unique()->values();
        $otras = DB::table('mapared_layers_routes')->whereIn('route_id', $cables)->where('layer_id', '!=', $layerId)
            ->get(['route_id', 'layer_id']);
        $capas = DB::table('mapared_layers')->whereIn('id', $otras->pluck('layer_id')->merge($cables)->push($layerId)->unique()->values())
            ->get(['id', 'classification', 'dialog', 'label', 'data', 'nombre_gen', 'lat', 'lng', 'coords'])->keyBy('id');

        $porCable = [];
        foreach ($cables as $cable) {
            $miembros = $otras->where('route_id', $cable)->pluck('layer_id')->unique()->values();
            $porCable[$cable] = $this->vecinos($capas->get($layerId), $capas->get($cable), $miembros->map(fn ($id) => $capas->get($id))->filter());
        }

        return $this->sinRepetidos($entradas, $porCable);
    }

    /**
     * #2498 — el mismo cable por dos entradas de la caja (entra y sale): la primera conserva los dos sentidos y las demás solo
     * el de «después», para no mandar dos veces al mismo vecino.
     */
    private function sinRepetidos(Collection $entradas, array $porCable): array
    {
        $out = [];
        $cablesVistos = [];
        foreach ($entradas->sortBy('id') as $e) {
            $cable = (int) $e->route_id;
            $destinos = $porCable[$e->route_id];
            if (isset($cablesVistos[$cable])) {
                $destinos = array_values(array_filter($destinos, fn ($d) => $d['sentido'] === 'despues'));
            }
            $cablesVistos[$cable] = true;
            $out[(int) $e->id] = ['cable_id' => $cable, 'destinos' => $destinos];
        }

        return $out;
    }

    /** @param Collection<int,object> $miembros */
    private function vecinos(?object $caja, ?object $cable, Collection $miembros): array
    {
        if ($miembros->isEmpty()) {
            return [];
        }
        $linea = $cable ? self::linea($cable->coords) : [];
        $aqui = $caja ? self::punto($caja) : null;
        if (count($linea) < 2 || $aqui === null) {
            return $miembros->map(fn ($m) => $this->destino($m, null, null))->values()->all();
        }
        // Un solo coseno para todo el cable: con el de cada punto, la longitud absoluta (~99°) inclina la línea.
        $cos = cos(deg2rad($aqui[1]));
        $linea = array_map(fn ($p) => self::metros($p, $cos), $linea);
        $sAqui = self::avance($linea, self::metros($aqui, $cos));
        $antes = $despues = null;
        $sinPunto = [];
        foreach ($miembros as $m) {
            $p = self::punto($m);
            if ($p === null) {
                $sinPunto[] = $m;
                continue;
            }
            $pm = self::metros($p, $cos);
            // #2498: una capa ligada al cable que no cae sobre su trazo (p. ej. el site de una derivación) no es vecina:
            // proyectarla la pegaba al inicio del trazo y salía como «siguiente».
            if (self::distancia($linea, $pm) > self::TOLERANCIA_M) {
                continue;
            }
            $s = self::avance($linea, $pm);
            if ($s < $sAqui && ($antes === null || $s > $antes[1])) {
                $antes = [$m, $s];
            } elseif ($s >= $sAqui && ($despues === null || $s < $despues[1])) {
                $despues = [$m, $s];
            }
        }
        $out = [];
        foreach (['antes' => $antes, 'despues' => $despues] as $sentido => $v) {
            if ($v) {
                $out[] = $this->destino($v[0], $sentido, (int) round(abs($v[1] - $sAqui)));
            }
        }

        return $out ?: array_map(fn ($m) => $this->destino($m, null, null), $sinPunto);
    }

    private function destino(object $capa, ?string $sentido, ?int $metros): array
    {
        $data = json_decode($capa->data ?? 'null', true) ?: [];
        $nombre = trim((string) ($data[$capa->label ?: 'name'] ?? '')) ?: trim((string) $capa->nombre_gen) ?: "Elemento {$capa->id}";

        return [
            'id' => (int) $capa->id,
            'tipo' => $capa->classification,
            'dialog' => $capa->dialog,
            'nombre' => $nombre,
            'es_caja' => in_array($capa->dialog, self::CAJAS, true),
            'abrible' => in_array($capa->dialog, self::ABRIBLES, true),
            'sentido' => $sentido,
            'metros' => $metros,
        ];
    }

    /** Punto [lng, lat] en grados. */
    private static function xy(float $lat, float $lng): array
    {
        return [$lng, $lat];
    }

    /** [lng, lat] → metros (equirrectangular local con el coseno de referencia): basta para ordenar y medir sobre un cable. */
    public static function metros(array $p, float $cos): array
    {
        return [$p[0] * 111320 * $cos, $p[1] * 110540];
    }

    private static function punto(object $capa): ?array
    {
        if (is_numeric($capa->lat ?? null) && is_numeric($capa->lng ?? null)) {
            return self::xy((float) $capa->lat, (float) $capa->lng);
        }
        $c = json_decode($capa->coords ?? 'null', true);
        if (is_array($c) && isset($c['lat'], $c['lng'])) {
            return self::xy((float) $c['lat'], (float) $c['lng']);
        }

        return null;
    }

    /** @return array<int,array{0:float,1:float}> puntos [lng, lat] en grados */
    public static function linea(?string $coords): array
    {
        $c = json_decode($coords ?? 'null', true);
        if (!is_array($c)) {
            return [];
        }
        $out = [];
        foreach ($c as $p) {
            if (is_array($p) && isset($p['lat'], $p['lng'])) {
                $out[] = self::xy((float) $p['lat'], (float) $p['lng']);
            } elseif (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
                $out[] = self::xy((float) $p[0], (float) $p[1]);
            }
        }

        return $out;
    }

    /** Metros desde el inicio de la línea hasta la proyección del punto sobre ella (línea y punto ya en metros). */
    public static function avance(array $linea, array $p): float
    {
        $mejor = INF;
        $s = $acum = 0.0;
        for ($i = 1, $n = count($linea); $i < $n; $i++) {
            [$ax, $ay] = $linea[$i - 1];
            [$bx, $by] = $linea[$i];
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $largo2 = $dx * $dx + $dy * $dy;
            $t = $largo2 > 0 ? max(0.0, min(1.0, (($p[0] - $ax) * $dx + ($p[1] - $ay) * $dy) / $largo2)) : 0.0;
            $d = hypot($ax + $t * $dx - $p[0], $ay + $t * $dy - $p[1]);
            if ($d < $mejor) {
                $mejor = $d;
                $s = $acum + $t * sqrt($largo2);
            }
            $acum += sqrt($largo2);
        }

        return $s;
    }

    /** Metros del punto al trazo (línea y punto ya en metros). */
    public static function distancia(array $linea, array $p): float
    {
        $mejor = INF;
        for ($i = 1, $n = count($linea); $i < $n; $i++) {
            [$ax, $ay] = $linea[$i - 1];
            [$bx, $by] = $linea[$i];
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $largo2 = $dx * $dx + $dy * $dy;
            $t = $largo2 > 0 ? max(0.0, min(1.0, (($p[0] - $ax) * $dx + ($p[1] - $ay) * $dy) / $largo2)) : 0.0;
            $mejor = min($mejor, hypot($ax + $t * $dx - $p[0], $ay + $t * $dy - $p[1]));
        }

        return $mejor;
    }
}
