<?php

namespace App\Modules\Addons\Inventario\Controllers\InventoryItemCustom;

use App\Http\Controllers\Base\CrudModalController;
use App\Http\HelpersModule\module\inventory\inventoryItemcustom\InventoryItemCustomModelDatatableHelper;
use Illuminate\Support\Facades\DB;
use App\Http\Repository\ModuleRepository;
use App\Http\Requests\module\inventory\inventory_item_custom\InventoryItemCustomModelCreateRequest;

class InventoryItemCustomModelController extends CrudModalController
{
    public function __construct(InventoryItemCustomModelDatatableHelper $helper)
    {
        parent::__construct($helper, new InventoryItemCustomModelCreateRequest());
        $this->data['model'] = 'App\Models\InventoryItemCustomModel';
        $this->data['url'] = 'meganet.module.inventory.inventory_item_custom.inventory_item_custom_model';
        $this->data['module'] = 'InventoryItemCustomModel';
        $this->data['module_id'] = $this->getModuleId();
    }

   public function getModuleId()
    {
        return (new ModuleRepository())->getModuleByName('InventoryItemCustomModel')->id;
    }

    public function destroy($id)
    {
        $modelo = $this->data['model']::findOrFail($id);

        // Borrado lógico (columna deleted_at): se rechaza si algún artículo usa el modelo.
        $enUso = DB::table('inventory_items')->where('inventory_item_custom_model_id', $id)->count();
        if ($enUso > 0) {
            return response()->json([
                'success' => false,
                'message' => "No se puede eliminar el modelo: lo usan $enUso artículo(s). Reasígnalos primero.",
            ], 422);
        }

        $modelo->delete();

        return response()->json(['success' => true, 'message' => 'El modelo se eliminó con éxito.'], 200);
    }

}
