<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Support\CableDeRuta;
use App\Modules\Addons\MapaRed\Support\TroncalesCercanas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * #2797 (F2b de #2782) — refleja las raquetas de una troncal en lo que se LEE: Total (`distance`) y
 * Calculada (`calculate_distance`) de la entrada. La BD guarda solo la distancia sobre el trazo; la reserva
 * se suma aquí con ReservaFibraService (sin otra fórmula). Sin raquetas, o con datos incoherentes, devuelve null
 * y todo queda idéntico a antes. «Real» no se toca: es medida de campo.
 */
class ReservaRutaService
{
    /** @return array<int, array<int, array{posicion: float, largo: float}>> id de la ruta => raquetas */
    public function raquetasPorRuta($rutas): array
    {
        $nombres = [];
        foreach ($rutas as $r) {
            if ($r) {
                $data = is_array($r->data) ? json_encode($r->data) : (string) $r->data;
                $nombres[(int) $r->id] = mb_substr(TroncalesCercanas::nombre((object) ['id' => $r->id, 'data' => $data, 'text' => $r->text]), 0, 255);
            }
        }
        if (! $nombres || ! Schema::hasTable('mapared_raquetas')) {
            return [];
        }
        $cables = CableDeRuta::existentes($nombres);
        if (! $cables) {
            return [];
        }
        $porCable = DB::table('mapared_raquetas')->whereIn('cable_id', collect($cables)->pluck('id')->all())
            ->orderBy('posicion_m')->get(['cable_id', 'posicion_m', 'largo_m'])->groupBy('cable_id');
        $salida = [];
        foreach ($cables as $rutaId => $cable) {
            if (isset($porCable[$cable->id])) {
                $salida[$rutaId] = $porCable[$cable->id]->map(fn ($x) => ['posicion' => (float) $x->posicion_m, 'largo' => (float) $x->largo_m])->all();
            }
        }

        return $salida;
    }

    /** @return array{total: float, calculada: float, reserva: float}|null */
    public function reflejar(array $raquetas, float $largoTrazo, float $calculada): ?array
    {
        if (! $raquetas) {
            return null;
        }
        $svc = new ReservaFibraService();
        try {
            return [
                'total' => round($svc->total($largoTrazo, $raquetas), 2),
                'calculada' => round($svc->distancia($calculada, $largoTrazo, $raquetas), 2),
                'reserva' => round($svc->sumaReserva($raquetas), 2),
            ];
        } catch (InvalidArgumentException) {
            return null; // raqueta fuera del trazo o punto fuera de rango: se deja el dato como está
        }
    }
}
