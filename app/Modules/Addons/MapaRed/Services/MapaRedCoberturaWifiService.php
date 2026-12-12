<?php

namespace App\Modules\Addons\MapaRed\Services;

use Illuminate\Support\Facades\DB;

/**
 * #2682 — capa «Cobertura Wi-Fi» del mapa de red: la señal la emite la ONU del cliente, no la caja.
 * Devuelve la ubicación de cada cliente que tiene una ONU registrada (olt_onus.client_id = id del
 * cliente, el mismo que client_main_information.client_id) y si alguna de sus ONUs está en línea.
 * La posición sale de client_main_information.geodata («lat,lng»), la misma que usa la capa Clientes.
 *
 * Solo lectura. No toca la cobertura vendible (MapaRedCoberturaService) ni su consulta.
 * No manda nombres ni datos del cliente: solo la clave del nodo del árbol (client-<id>) para que el
 * mapa pueda aplicar «Solo de rutas encendidas».
 */
class MapaRedCoberturaWifiService
{
    /** Tope de puntos por respuesta; el mapa además solo dibuja los del área visible. */
    public const LIMITE = 20000;

    /** @return array{puntos: array<int, array{key: string, lat: float, lng: float, en_linea: bool}>, truncado: bool} */
    public function puntos(int $limite = self::LIMITE): array
    {
        $filas = DB::table('client_main_information as c')
            ->join('olt_onus as o', 'o.client_id', '=', 'c.client_id')
            ->whereNotNull('c.geodata')
            ->where('c.geodata', '<>', '')
            ->groupBy('c.id', 'c.geodata')
            ->orderBy('c.id')
            ->limit($limite + 1)
            ->get([
                'c.id',
                'c.geodata',
                DB::raw("MAX(o.status = 'Online') AS en_linea"),
            ]);

        $truncado = $filas->count() > $limite;
        $puntos = [];
        foreach ($filas->take($limite) as $fila) {
            $coords = $this->coordenadas($fila->geodata);
            if ($coords === null) {
                continue;
            }
            $puntos[] = [
                'key' => 'client-' . $fila->id,
                'lat' => $coords[0],
                'lng' => $coords[1],
                'en_linea' => (bool) $fila->en_linea,
            ];
        }

        return ['puntos' => $puntos, 'truncado' => $truncado];
    }

    /** «lat,lng» → [lat, lng] válidos, o null. */
    private function coordenadas(?string $geodata): ?array
    {
        $partes = explode(',', (string) $geodata);
        if (count($partes) !== 2 || !is_numeric(trim($partes[0])) || !is_numeric(trim($partes[1]))) {
            return null;
        }
        $lat = (float) trim($partes[0]);
        $lng = (float) trim($partes[1]);
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
            return null;
        }

        return [$lat, $lng];
    }
}
