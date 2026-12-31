<?php

namespace App\Modules\Addons\Inventario\Services;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryItemStock;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * #2615 (c) — «Corregir» un movimiento de inventario sin editarlo ni borrarlo: crea un movimiento contrario de tipo
 * «Corrección» (del destino de vuelta al origen, misma cantidad) que dice cuál corrige y por qué, y marca el original
 * como corregido para que no se corrija otra vez. La existencia se ajusta SOLO por este movimiento nuevo.
 *
 * Quién guarda existencia: almacén, técnico (un usuario que tenía o recibió material) y cliente. Un proveedor, una
 * orden o el usuario que solo registró un ingreso no guardan existencia: de ese lado no se suma ni se resta.
 * Detrás de la clave inventario.corregir_movimientos (encendida por defecto desde #3372).
 */
class CorreccionMovimientoService
{
    private const GUARDAN = ['Almacén', 'Técnico', 'Cliente'];

    public function corregir(int $id, string $motivo, ?User $por): InventoryMovement
    {
        abort_unless(MovimientoPresentacion::correccionActiva(), 403, 'La corrección de movimientos está apagada.');
        abort_unless($por && $por->can('inventory_movement_edit_inventory_movement'), 403, 'No tienes permiso para corregir movimientos.');
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'El motivo es obligatorio.']);
        }
        if (mb_strlen($motivo) > 255) {
            throw ValidationException::withMessages(['motivo' => 'El motivo no puede pasar de 255 caracteres.']);
        }

        return DB::transaction(function () use ($id, $motivo, $por) {
            $m = InventoryMovement::lockForUpdate()->findOrFail($id);
            $p = (new MovimientoPresentacion())->preparar(collect([$m]))->de($m);
            if (! MovimientoPresentacion::corregible($m, $p)) {
                throw ValidationException::withMessages(['movimiento' => $m->corregido_por_movimiento_id
                    ? 'Este movimiento ya se corrigió (movimiento ' . $m->corregido_por_movimiento_id . ').'
                    : 'Este movimiento no se puede corregir: solo los aceptados que no son corrección.']);
            }
            // Solo el responsable del almacén (o administración) corrige lo que toca su almacén (candado #2375 si está encendido).
            InventoryStore::exigirNivel($por, $m->movementable_to_type, $m->movementable_to_id, 'responsable');
            InventoryStore::exigirNivel($por, $m->movementable_from_type, $m->movementable_from_id, 'responsable');

            $cant = (float) $m->quantity;
            if ($cant <= 0) {
                throw ValidationException::withMessages(['movimiento' => 'El movimiento no tiene una cantidad que corregir.']);
            }

            // 1. Sale del destino original (si guarda existencia). Un cliente sin registro de existencia no resta nada.
            if (in_array($p['destino']['tipo'], self::GUARDAN, true)) {
                $st = InventoryItemStock::where(['inventory_item_id' => $m->inventory_item_id, 'modelable_id' => $m->movementable_to_id,
                    'modelable_type' => $m->movementable_to_type])->lockForUpdate()->first();
                if ($st || $p['destino']['tipo'] !== 'Cliente') {
                    if (! $st || (float) $st->current_stock < $cant) {
                        throw ValidationException::withMessages(['movimiento' => 'No se puede corregir: ' . ($p['destino']['nombre'] ?: 'el destino')
                            . ' ya no tiene esa cantidad. Disponible ' . (float) ($st->current_stock ?? 0) . ', a corregir ' . $cant . '.']);
                    }
                    $st->decrement('current_stock', $cant);
                    if ($m->store_zone_id && $m->movementable_to_type === InventoryStore::class) {
                        (new \App\Services\InventoryService())->findOrCreateInventoryStoreZone($m->inventory_item_id, $m->store_zone_id, $m->movementable_to_id)
                            ->decrement('quantity', $cant);
                    }
                }
            }

            // 2. Vuelve al origen original (si guarda existencia).
            if (in_array($p['origen']['tipo'], self::GUARDAN, true)) {
                InventoryItemStock::firstOrCreate(['inventory_item_id' => $m->inventory_item_id, 'modelable_id' => $m->movementable_from_id,
                    'modelable_type' => $m->movementable_from_type], ['current_stock' => 0])->increment('current_stock', $cant);
                if ($m->store_zone_id && $m->movementable_from_type === InventoryStore::class) {
                    (new \App\Services\InventoryService())->findOrCreateInventoryStoreZone($m->inventory_item_id, $m->store_zone_id, $m->movementable_from_id)
                        ->increment('quantity', $cant);
                }
            }

            $nuevo = InventoryMovement::create([
                'inventory_item_id' => $m->inventory_item_id,
                // La columna `type` es enum(Entrada, Salida): la corrección guarda el tipo contrario y se reconoce por
                // corrige_movimiento_id (se presenta como «Corrección»). Así los reportes que suman Entrada/Salida no cambian.
                'type' => $m->type === C::INVENTORY_MOVEMENT_TYPE_ENTRADA ? C::INVENTORY_MOVEMENT_TYPE_SALIDA : C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                'quantity' => $m->quantity,
                'description' => 'Corrige el movimiento ' . $m->id . ': ' . $motivo,
                'movementable_from_id' => $m->movementable_to_id, 'movementable_from_type' => $m->movementable_to_type,
                'movementable_to_id' => $m->movementable_from_id, 'movementable_to_type' => $m->movementable_from_type,
                'store_zone_id' => $m->store_zone_id,
                'status' => C::INVENTORY_MOVEMENT_ACCEPTED,
                'corrige_movimiento_id' => $m->id,
                'motivo_correccion' => $motivo,
            ]);
            // El original no se edita: solo se marca cuál lo corrigió (sin tocar updated_at ni updated_by).
            InventoryMovement::where('id', $m->id)->update(['corregido_por_movimiento_id' => $nuevo->id, 'updated_at' => $m->updated_at]);

            activity('inventario')->performedOn($nuevo)->causedBy($por)->withProperties([
                'movimiento_original' => $m->id, 'movimiento_correccion' => $nuevo->id, 'motivo' => $motivo,
                'articulo' => $m->inventory_item_id, 'cantidad' => $m->quantity,
            ])->log('Corrección de movimiento');

            return $nuevo;
        });
    }
}
