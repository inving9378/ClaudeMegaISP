<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\MapaRed\Services\PotenciaEsperadaCajaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 30-nov-2026 (David: «toma el valor de ahí», de las cajas del Mapa de Red): la potencia contra la que se compara la
 * ONU de un cliente al cerrar su orden. La caja es la del puerto del Mapa de Red ligado a su ficha
 * (mapared_devices_ports.client_id = client_main_information.id). La referencia es:
 *  1. la potencia esperada de sus salidas, calculada desde la OLT y la ruta (PotenciaEsperadaCajaService, #1696/#2087);
 *  2. si la caja todavía no la tiene, lo que reciben los demás clientes de esa caja (mediana de su última lectura).
 * Sin caja o sin ninguna de las dos, no hay referencia (null) y no se compara.
 */
class ReferenciaCajaService
{
    /** Misma tolerancia que el Mapa de Red para avisar de una desviación. */
    public const TOLERANCIA_DB = PotenciaEsperadaCajaService::DESVIACION_ALERTA_DB;

    /** @return array{layer_id:int, min_dbm:float, max_dbm:float, fuente:string, clientes?:int}|null */
    public function para(?int $fichaId, ?int $excluirOnuId = null): ?array
    {
        if (! $fichaId || ! Schema::hasTable('mapared_devices_ports')) {
            return null;
        }
        $layerId = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->where('p.client_id', $fichaId)->whereNotNull('d.layer_id')->orderByDesc('p.id')->value('d.layer_id');
        if (! $layerId) {
            return null;
        }

        try {
            $r = app(PotenciaEsperadaCajaService::class)->calcular((int) $layerId);
            $v = array_values(array_filter(array_column($r['salidas'] ?? [], 'esperado_dbm'), 'is_numeric'));
            if ($v) {
                return ['layer_id' => (int) $layerId, 'min_dbm' => (float) min($v), 'max_dbm' => (float) max($v), 'fuente' => 'esperada'];
            }
        } catch (\Throwable $e) {
            Log::info('[ReferenciaCaja] sin potencia esperada para la caja ' . $layerId . ': ' . $e->getMessage());
        }

        $otros = DB::table('mapared_devices_ports as p')->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->join('client_main_information as cmi', 'cmi.id', '=', 'p.client_id')
            ->join('olt_onus as o', 'o.client_id', '=', 'cmi.client_id')
            ->where('d.layer_id', $layerId)->where('p.client_id', '!=', $fichaId)
            ->when($excluirOnuId, fn ($q) => $q->where('o.id', '!=', $excluirOnuId))
            ->whereNotNull('o.signal_1490')
            ->pluck('o.signal_1490')->map(fn ($x) => (float) $x)->filter(fn ($x) => $x < 0 && $x > -40)->sort()->values();
        if ($otros->count() < 2) {
            return null;
        }
        $n = $otros->count();
        $mediana = $n % 2 ? $otros[intdiv($n, 2)] : ($otros[$n / 2 - 1] + $otros[$n / 2]) / 2;

        return ['layer_id' => (int) $layerId, 'min_dbm' => round($mediana, 2), 'max_dbm' => round($mediana, 2), 'fuente' => 'medida', 'clientes' => $n];
    }
}
