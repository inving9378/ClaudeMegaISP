<?php

namespace App\Modules\Addons\Talento\Services;

use App\Http\Controllers\Utils\ComunConstantsController;
use App\Models\InventoryItemStock;
use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderChecklistItem;
use App\Modules\Addons\Talento\Support\OrdenEquipo;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * #1202 punto 4 — al validarse una orden, el material ligado a un artículo del inventario sale de la
 * custodia de su responsable, con un movimiento de salida hacia la orden (se ve en «Mi material» y en
 * Inventario). Decisiones de David (16-nov):
 * - Solo lo que se cuenta por pieza. El material en paquete (carrete, caja, botella) no se liga en la
 *   plantilla: se anota en la orden y no se descuenta.
 * - Si la custodia no alcanza, se descuenta lo que hay (nunca queda en negativo) y la diferencia queda
 *   como faltante para que almacén la revise. La orden se valida igual.
 * - En una orden de equipo, de la custodia del responsable (el líder).
 * Cuándo: al validarse la orden (con la revisión del supervisor, al validarla; sin ella, al terminarla).
 * Cada renglón se descuenta una sola vez (custodia_at).
 */
class CustodiaMaterialService
{
    public function __construct(private InventoryService $inventario)
    {
    }

    /** @return array{descontados: int, faltantes: int} cuántos renglones se descontaron y a cuántos les faltó custodia */
    public function descontarAlValidar(Task $task): array
    {
        app(\App\Modules\Addons\Inventario\Services\ConsumoPlantillaService::class)->prellenar($task); // #2484 (con la clave apagada no hace nada)
        $renglones = TalentoWorkOrderChecklistItem::where('tarea_id', $task->id)
            ->whereNotNull('inventory_item_id')->whereNull('custodia_at')->where('cantidad_usada', '>', 0)
            ->orderBy('sort_order')->orderBy('id')->get();
        $resumen = ['descontados' => 0, 'faltantes' => 0];
        if ($renglones->isEmpty()) {
            return $resumen;
        }

        $userId = OrdenEquipo::responsableUserId($task);
        $faltantes = [];
        DB::transaction(function () use ($task, $renglones, $userId, &$resumen, &$faltantes) {
            foreach ($renglones as $r) {
                $usada = (int) round((float) $r->cantidad_usada);
                $stock = $userId ? InventoryItemStock::where([
                    'inventory_item_id' => $r->inventory_item_id,
                    'modelable_id'      => $userId,
                    'modelable_type'    => User::class,
                ])->lockForUpdate()->first() : null;
                $sale = min($usada, max(0, (int) ($stock->current_stock ?? 0)));

                $movimientoId = null;
                if ($sale > 0) {
                    $salida = ComunConstantsController::INVENTORY_MOVEMENT_TYPE_SALIDA;
                    $movimientoId = $this->inventario->addMovementInventoryItemByType(
                        $r->inventory_item_id, $sale, $salida, "Usado en la orden #{$task->id} ({$r->label})",
                        $task->id, Task::class, $userId, User::class, null, false, 'accepted'
                    )->id;
                    $this->inventario->updateInventoryStock($r->inventory_item_id, $sale, $salida, $task->id, Task::class, $userId, User::class);
                    $resumen['descontados']++;
                }
                if ($usada > $sale) {
                    $resumen['faltantes']++;
                    $faltantes[] = ['material' => $r->label, 'inventory_item_id' => $r->inventory_item_id, 'usado' => $usada, 'descontado' => $sale, 'faltante' => $usada - $sale];
                }

                $r->forceFill([
                    'custodia_descontada'    => $sale,
                    'custodia_faltante'      => $usada - $sale,
                    'custodia_user_id'       => $userId,
                    'custodia_movimiento_id' => $movimientoId,
                    'custodia_at'            => now(),
                ])->save();
            }
        });

        // Lo que faltó queda en el historial para que almacén lo revise.
        if ($faltantes) {
            activity('talento')->performedOn($task)
                ->withProperties(['responsable_user_id' => $userId, 'faltantes' => $faltantes])
                ->log("Material faltante en la custodia al validar la orden #{$task->id}");
        }

        return $resumen;
    }
}
