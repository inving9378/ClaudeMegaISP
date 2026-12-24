<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Http\Controllers\Utils\ComunConstantsController;
use App\Models\InventoryItem;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * #2430 (drop B1) — descuenta de inventario los metros de fibra de un drop (`mapared_drops`, #2428).
 * El artículo debe tener unidad = 'metro' (el stock es entero: se redondea hacia arriba).
 * Idempotente: marca `fibra_descontada_m` en el drop y no vuelve a descontar. La longitud es la del drop
 * (#2428), no se guarda otra copia en el enlace de servicio.
 * Nunca lanza: devuelve ['ok'=>bool,'motivo'=>?string,'metros'=>int].
 * Aún sin conectar al alta del drop (falta elegir la custodia que entrega la fibra).
 */
class ConsumoFibraDropService
{
    public function __construct(private InventoryService $inventario)
    {
    }

    /** @param string $custodiaType clase del dueño del stock (p.ej. App\Models\User), $custodiaId su id */
    public function descontar(MapaRedDrop $drop, int $inventoryItemId, string $custodiaType, int $custodiaId): array
    {
        if ($drop->fibra_descontada_m !== null) {
            return $this->r(true, 'ya_descontado', (int) $drop->fibra_descontada_m);
        }
        // #3106 — reconectar usa el cable que ya estaba tendido: no sale fibra del inventario.
        if ($drop->reconectado_at !== null) {
            return $this->r(true, 'reconectado_sin_consumo', 0);
        }
        $metros = (int) ceil((float) $drop->longitud_m);
        if ($metros <= 0) {
            return $this->r(false, 'sin_longitud', 0);
        }
        $item = InventoryItem::find($inventoryItemId);
        if (! $item || $item->unidad !== 'metro') {
            return $this->r(false, 'articulo_no_es_metro', 0);
        }

        try {
            DB::transaction(function () use ($drop, $inventoryItemId, $custodiaType, $custodiaId, $metros) {
                $desc = 'Fibra de drop #' . $drop->id . ' (' . $metros . ' m)';
                $this->inventario->addMovementInventoryItemByType(
                    $inventoryItemId, $metros, ComunConstantsController::INVENTORY_MOVEMENT_TYPE_SALIDA, $desc,
                    $custodiaId, $custodiaType, $custodiaId, $custodiaType, null, false, 'accepted'
                );
                $this->inventario->updateInventoryStock(
                    $inventoryItemId, $metros, ComunConstantsController::INVENTORY_MOVEMENT_TYPE_SALIDA,
                    $custodiaId, $custodiaType, $custodiaId, $custodiaType
                );
                $drop->update(['fibra_descontada_m' => $metros]);
            });
        } catch (\Throwable $e) {
            return $this->r(false, 'error: ' . $e->getMessage(), 0);
        }

        return $this->r(true, null, $metros);
    }

    private function r(bool $ok, ?string $motivo, int $metros): array
    {
        return ['ok' => $ok, 'motivo' => $motivo, 'metros' => $metros];
    }
}
