<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use Illuminate\Support\Facades\DB;

/**
 * M6 (item #1306) — convierte un elemento de mapa de "proyecto" a "red principal" (classification
 * project → network) de forma idempotente, auditada y reversible.
 *
 * El guardado pasa por Eloquent a propósito: los eventos de MapaRedLayer ya escriben el renglón de
 * MapaRedHistorial (campo `classification`) e invalidan la caché de nodos, cosa que el
 * DB::statement de LayersController::changeClassification no hace. Ese renglón es además el
 * `estado_previo` que usa la reversa, así que no hace falta tabla nueva.
 *
 * Resultado: ['ok'=>bool, 'cambio'=>bool, 'motivo'=>?string, 'estado_previo'=>?string, 'layer'=>?MapaRedLayer]
 */
class ConvertirElementoARedService
{
    public const MOTIVO_NO_EXISTE = 'elemento_no_existe';
    public const MOTIVO_SIN_COORDS = 'sin_coordenadas';
    public const MOTIVO_NAP_SIN_PUERTOS = 'nap_sin_puertos_ni_splitter';
    public const MOTIVO_TENDIDO_INCOMPLETO = 'tendido_sin_dos_extremos';
    public const MOTIVO_SIN_HISTORIAL = 'sin_estado_previo';

    public function convertir(int $layerId): array
    {
        return DB::transaction(function () use ($layerId) {
            $layer = MapaRedLayer::query()->lockForUpdate()->find($layerId);
            if (! $layer) {
                return $this->falla(self::MOTIVO_NO_EXISTE);
            }
            if ($layer->classification === 'network') {
                return ['ok' => true, 'cambio' => false, 'motivo' => null, 'estado_previo' => 'network', 'layer' => $layer];
            }
            if ($motivo = $this->validar($layer)) {
                return $this->falla($motivo);
            }

            $previo = $layer->classification;
            $layer->classification = 'network';
            $layer->save(); // historial + invalidación de caché vía eventos del modelo

            return ['ok' => true, 'cambio' => true, 'motivo' => null, 'estado_previo' => $previo, 'layer' => $layer];
        });
    }

    /** Restaura la clasificación anterior a la última conversión registrada en el historial. */
    public function revertir(int $layerId): array
    {
        return DB::transaction(function () use ($layerId) {
            $layer = MapaRedLayer::query()->lockForUpdate()->find($layerId);
            if (! $layer) {
                return $this->falla(self::MOTIVO_NO_EXISTE);
            }
            if ($layer->classification !== 'network') {
                return ['ok' => true, 'cambio' => false, 'motivo' => null, 'estado_previo' => $layer->classification, 'layer' => $layer];
            }

            $registro = MapaRedHistorial::query()
                ->where('entidad_tipo', MapaRedLayer::class)
                ->where('entidad_id', $layerId)
                ->where('accion', 'editar')
                ->where('campo', 'classification')
                ->where('valor_nuevo', 'network')
                ->whereNotNull('valor_anterior')
                ->orderByDesc('id')
                ->first();
            if (! $registro) {
                return $this->falla(self::MOTIVO_SIN_HISTORIAL);
            }

            $layer->classification = $registro->valor_anterior;
            $layer->save();

            return ['ok' => true, 'cambio' => true, 'motivo' => null, 'estado_previo' => 'network', 'layer' => $layer];
        });
    }

    private function validar(MapaRedLayer $layer): ?string
    {
        $coords = $layer->coords;
        if (empty($coords)) {
            return self::MOTIVO_SIN_COORDS;
        }

        if ($layer->dialog === 'route') {
            return is_array($coords) && count($coords) >= 2 ? null : self::MOTIVO_TENDIDO_INCOMPLETO;
        }

        if ($layer->dialog === 'service_box' || $layer->dialog === 'junction_box') {
            $conPuertos = MapaRedPuerto::query()
                ->delDueno(MapaRedLayer::class, $layer->id)
                ->where('rol', MapaRedPuerto::ROL_NAP_SALIDA)
                ->exists();

            return ($conPuertos || count($layer->devices) > 0) ? null : self::MOTIVO_NAP_SIN_PUERTOS;
        }

        return null;
    }

    private function falla(string $motivo): array
    {
        return ['ok' => false, 'cambio' => false, 'motivo' => $motivo, 'estado_previo' => null, 'layer' => null];
    }
}
