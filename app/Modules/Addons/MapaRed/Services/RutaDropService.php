<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #3274 — trazo estimado caja→cliente. Orden de preferencia: POSTES, CALLES (aún sin fuente) y recta; #4366: la recta sale marcada «sin poste» en el mapa.
 * La longitud de la ruta se guarda aparte (`mapared_drop_rutas`): `mapared_drops.longitud_m` no se toca.
 *
 * Regla por postes, sobre la recta caja→cliente:
 *  - solo sirven los postes entre sus dos extremos y apartados de la recta no más que `desvio_max_fraccion` de su largo;
 *  - cada salto (caja→poste, poste→poste, poste→cliente) mide `tramo_max_m` o menos y siempre avanza hacia el cliente;
 *  - entre las cadenas posibles gana la de menor suma de cuadrados de los saltos (pasa por los postes del camino);
 *  - si ninguna cadena llega completa, o no usa ningún poste, el trazo es la recta.
 * Los dos parámetros están en `config('mapared.drop_postes')`.
 */
class RutaDropService
{
    public const TOPE = 300; // igual que TOPE_DROPS del mapa: lo que no se dibuja no se calcula

    private const METROS_POR_GRADO = 111320.0;

    /**
     * Trazos por postes de los drops de una ruta encendida; los que salen rectos no se devuelven (el mapa ya los pinta).
     * Una sola consulta de postes para toda la zona, sin consultas por cliente.
     *
     * @param  array  $cajas  `cajas` de la ruta (id, posicion, cliente_ids)
     * @param  array  $clientes  `clientes_mapa` de la ruta (id, lat, lng)
     * @return array<int,array{caja:int,cliente:int,coords:array,longitud_m:float}>
     */
    public function deRuta(array $cajas, array $clientes): array
    {
        $pos = [];
        foreach ($clientes as $c) {
            $pos[$c['id']] = [(float) $c['lat'], (float) $c['lng']];
        }
        $pares = [];
        foreach ($cajas as $caja) {
            foreach ($caja['cliente_ids'] as $id) {
                if (isset($pos[$id]) && count($pares) < self::TOPE) {
                    $pares[] = [(int) $caja['id'], (int) $id, [(float) $caja['posicion']['lat'], (float) $caja['posicion']['lng']], $pos[$id]];
                }
            }
        }
        if (! $pares) {
            return [];
        }
        $recta = max(array_map(fn ($p) => $this->longitud([$p[2], $p[3]]), $pares));
        $postes = $this->postesDeZona(
            array_merge(array_column($pares, 2), array_column($pares, 3)),
            $recta * (float) config('mapared.drop_postes.desvio_max_fraccion'),
        );
        $porPostes = $rectos = [];
        foreach ($pares as [$caja, $cliente, $a, $b]) {
            $coords = $this->porPostes($a, $b, $postes) ?? $this->porCalles($a, $b);
            if ($coords === null) {
                $rectos[] = [$caja, $cliente];
                continue;
            }
            $porPostes[] = ['caja' => $caja, 'cliente' => $cliente, 'coords' => $coords, 'longitud_m' => round($this->longitud($coords), 2)];
        }
        $this->guardar($porPostes, $rectos);

        return $porPostes;
    }

    /**
     * #3352 — tramo final de la ruta de luz (caja → domicilio), SOLO LECTURA. Por postes si hay cadena; si no, recta
     * marcada `aproximado`. Sin caja o sin alguna de las dos ubicaciones no hay `coords` y `aviso` dice qué falta.
     *
     * @param  int  $clientId  `client_main_information.id` (el de `mapared_devices_ports.client_id`)
     * @return array{coords:?array,aproximado:?bool,longitud_m:?float,aviso:?string}
     */
    public function tramoFinal(?int $cajaId, int $clientId): array
    {
        $sin = fn (string $aviso) => ['coords' => null, 'aproximado' => null, 'longitud_m' => null, 'aviso' => $aviso];
        if (! $cajaId) {
            return $sin('El puerto del cliente no está en una caja de servicio.');
        }
        $c = DB::table('mapared_layers')->where('id', $cajaId)->first(['lat', 'lng', 'coords']);
        $j = $c ? json_decode((string) $c->coords, true) : null;
        $caja = $c ? $this->punto($c->lat ?? $j['lat'] ?? null, $c->lng ?? $j['lng'] ?? null) : null;
        if (! $caja) {
            return $sin('La caja de servicio no tiene ubicación.');
        }
        // La misma fuente que el marcador del cliente en el mapa.
        $geo = explode(',', (string) DB::table('client_main_information')->where('id', $clientId)->value('geodata'), 2);
        $cliente = $this->punto(trim($geo[0]), trim($geo[1] ?? ''));
        if (! $cliente) {
            return $sin('El cliente no tiene ubicación registrada.');
        }
        $margen = $this->longitud([$caja, $cliente]) * (float) config('mapared.drop_postes.desvio_max_fraccion');
        $porPostes = $this->porPostes($caja, $cliente, $this->postesDeZona([$caja, $cliente], $margen));
        $coords = $porPostes ?? [$caja, $cliente];

        return [
            'coords' => $coords,
            'aproximado' => $porPostes === null,
            'longitud_m' => round($this->longitud($coords), 2),
            'aviso' => $porPostes === null ? 'Sin traza por postes: el tramo final al cliente es aproximado (línea recta).' : null,
        ];
    }

    /** @return ?array{0:float,1:float} null si no es un punto utilizable (incluye el 0,0) */
    private function punto(mixed $lat, mixed $lng): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return (float) $lat == 0.0 && (float) $lng == 0.0 ? null : [(float) $lat, (float) $lng];
    }

    /** @return array<int,array{0:float,1:float}>|null caja, postes y cliente; null si no hay postes útiles */
    public function porPostes(array $caja, array $cliente, array $postes): ?array
    {
        // Plano local en metros con origen en la caja; suficiente a la escala de un drop.
        $kx = self::METROS_POR_GRADO * cos(deg2rad($caja[0]));
        $bx = ($cliente[1] - $caja[1]) * $kx;
        $by = ($cliente[0] - $caja[0]) * self::METROS_POR_GRADO;
        $largo = hypot($bx, $by);
        if ($largo <= 0) {
            return null;
        }
        $tramoMax = (float) config('mapared.drop_postes.tramo_max_m');
        $desvioMax = $largo * (float) config('mapared.drop_postes.desvio_max_fraccion');
        $nodos = [];
        foreach ($postes as $p) {
            $x = ($p[1] - $caja[1]) * $kx;
            $y = ($p[0] - $caja[0]) * self::METROS_POR_GRADO;
            $avance = ($x * $bx + $y * $by) / $largo;
            if ($avance > 0 && $avance < $largo && abs($x * $by - $y * $bx) / $largo <= $desvioMax) {
                $nodos[] = [$avance, $x, $y, $p];
            }
        }
        if (! $nodos) {
            return null;
        }
        usort($nodos, fn ($m, $n) => $m[0] <=> $n[0]);
        array_unshift($nodos, [0.0, 0.0, 0.0, $caja]);
        $nodos[] = [$largo, $bx, $by, $cliente];

        // Ordenados por avance, basta una pasada: el mejor costo para llegar a cada nodo desde los anteriores.
        $costo = [0 => 0.0];
        $previo = [];
        $n = count($nodos);
        for ($j = 1; $j < $n; $j++) {
            for ($i = $j - 1; $i >= 0 && $nodos[$j][0] - $nodos[$i][0] <= $tramoMax; $i--) {
                if (! isset($costo[$i]) || $nodos[$j][0] <= $nodos[$i][0]) {
                    continue;
                }
                $d = hypot($nodos[$j][1] - $nodos[$i][1], $nodos[$j][2] - $nodos[$i][2]);
                if ($d <= $tramoMax && $costo[$i] + $d * $d < ($costo[$j] ?? INF)) {
                    $costo[$j] = $costo[$i] + $d * $d;
                    $previo[$j] = $i;
                }
            }
        }
        if (! isset($previo[$n - 1]) || $previo[$n - 1] === 0) {
            return null;
        }
        $coords = [];
        for ($i = $n - 1; $i !== 0; $i = $previo[$i]) {
            $coords[] = $nodos[$i][3];
        }
        $coords[] = $caja;

        return array_reverse($coords);
    }

    /** Punto de extensión: respaldo por calles. Todavía no hay fuente de calles cargada. */
    protected function porCalles(array $caja, array $cliente): ?array
    {
        return null;
    }

    public function longitud(array $coords): float
    {
        $m = 0.0;
        for ($i = 1; $i < count($coords); $i++) {
            [$a, $b] = [$coords[$i - 1], $coords[$i]];
            $h = sin(deg2rad($b[0] - $a[0]) / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin(deg2rad($b[1] - $a[1]) / 2) ** 2;
            $m += 2 * 6371000 * asin(min(1.0, sqrt($h)));
        }

        return $m;
    }

    /** Postes de la caja envolvente de todos los puntos, en una consulta. Los que no tienen lat/lng traen `coords`. */
    private function postesDeZona(array $puntos, float $margenM): array
    {
        $lats = array_column($puntos, 0);
        $lngs = array_column($puntos, 1);
        $mLat = $margenM / self::METROS_POR_GRADO;
        $mLng = $mLat / max(0.1, cos(deg2rad($lats[0])));
        $filas = DB::table('mapared_layers')->where('dialog', 'pole')
            ->where(fn ($q) => $q->whereNull('lat')->orWhere(fn ($z) => $z
                ->whereBetween('lat', [min($lats) - $mLat, max($lats) + $mLat])
                ->whereBetween('lng', [min($lngs) - $mLng, max($lngs) + $mLng])))
            ->orderBy('id')->get(['lat', 'lng', 'coords']);
        $out = [];
        foreach ($filas as $f) {
            $c = $f->lat !== null && $f->lng !== null ? ['lat' => $f->lat, 'lng' => $f->lng] : json_decode((string) $f->coords, true);
            if (isset($c['lat'], $c['lng'])) {
                $out[] = [(float) $c['lat'], (float) $c['lng']];
            }
        }

        return $out;
    }

    /** Guarda la longitud por postes y olvida la de los pares que volvieron a ser rectos. */
    private function guardar(array $porPostes, array $rectos): void
    {
        if (! Schema::hasTable('mapared_drop_rutas')) {
            return;
        }
        if ($rectos) {
            DB::table('mapared_drop_rutas')->where(function ($q) use ($rectos) {
                foreach ($rectos as [$caja, $cliente]) {
                    $q->orWhere(fn ($p) => $p->where('caja_layer_id', $caja)->where('client_main_information_id', $cliente));
                }
            })->delete();
        }
        if ($porPostes) {
            $ahora = now();
            DB::table('mapared_drop_rutas')->upsert(array_map(fn ($d) => [
                'caja_layer_id' => $d['caja'], 'client_main_information_id' => $d['cliente'],
                'longitud_ruta_m' => $d['longitud_m'], 'created_at' => $ahora, 'updated_at' => $ahora,
            ], $porPostes), ['caja_layer_id', 'client_main_information_id'], ['longitud_ruta_m', 'updated_at']);
        }
    }
}
