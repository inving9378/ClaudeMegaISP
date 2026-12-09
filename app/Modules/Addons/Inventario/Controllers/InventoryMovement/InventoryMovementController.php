<?php

namespace App\Modules\Addons\Inventario\Controllers\InventoryMovement;


use App\Http\Controllers\Base\CrudModalController;
use App\Http\HelpersModule\module\inventory\inventorymovement\InventoryMovementDatatableHelper;
use App\Http\Repository\ModuleRepository;
use App\Http\Requests\module\inventory\inventory_movement\InventoryMovementCreateRequest;

class InventoryMovementController extends CrudModalController
{
    public function __construct(InventoryMovementDatatableHelper $helper)
    {
        parent::__construct($helper, new InventoryMovementCreateRequest());
        $this->data['model'] = 'App\Models\InventoryMovement';
        $this->data['url'] = 'meganet.module.inventory.inventory_movement';
        $this->data['module'] = 'InventoryMovement';
        $this->data['module_id'] = $this->getModuleId();
    }

    /** #2375: editar o borrar un movimiento que toca un almacén es solo del responsable de ese almacén. */
    private function exigirResponsable($id): void
    {
        $m = $this->data['model']::find($id);
        if ($m) {
            \App\Models\InventoryStore::exigirNivel(auth()->user(), $m->movementable_to_type, $m->movementable_to_id, 'responsable');
            \App\Models\InventoryStore::exigirNivel(auth()->user(), $m->movementable_from_type, $m->movementable_from_id, 'responsable');
        }
    }

    public function update(\Illuminate\Http\Request $request, $id)
    {
        $this->exigirResponsable($id);

        return parent::update($request, $id);
    }

    public function destroy($id)
    {
        $this->exigirResponsable($id);

        return parent::destroy($id);
    }

    /** #2615: detalle del movimiento y del documento de donde viene (solo lectura). */
    public function ver($id)
    {
        $m = $this->data['model']::with(['inventory_item', 'user'])->findOrFail($id);
        $pres = (new \App\Modules\Addons\Inventario\Services\MovimientoPresentacion())->preparar(collect([$m]));
        $d = $pres->detalle($m);
        $p = $pres->de($m);
        $d['puede_corregir'] = \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::correccionActiva()
            && (bool) auth()->user()?->can('inventory_movement_edit_inventory_movement')
            && \App\Modules\Addons\Inventario\Services\MovimientoPresentacion::corregible($m, $p);

        return response()->json($d);
    }

    /** #2615: crea el movimiento contrario de tipo «Corrección» (no edita ni borra el original). */
    public function corregir(\Illuminate\Http\Request $request, $id)
    {
        $request->validate(['motivo' => 'required|string|max:255']);
        $nuevo = (new \App\Modules\Addons\Inventario\Services\CorreccionMovimientoService())
            ->corregir((int) $id, (string) $request->input('motivo'), auth()->user());

        return response()->json(['ok' => true, 'id' => $nuevo->id, 'message' => 'Movimiento ' . $id . ' corregido con el movimiento ' . $nuevo->id . '.']);
    }

    public function getModuleId()
    {
        return (new ModuleRepository())->getModuleByName('InventoryMovement')->id;
    }
}
