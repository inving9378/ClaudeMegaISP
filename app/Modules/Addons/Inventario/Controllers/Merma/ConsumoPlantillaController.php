<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Inventario\Services\ConsumoPlantillaService;
use Illuminate\Http\Request;

/** #2484 — plantilla de consumo por tipo de orden (API JSON, editable por el administrador). Permiso de la pantalla de artículos. */
class ConsumoPlantillaController extends Controller
{
    /** #2495 — pantalla de captura. Con la clave apagada, 404. */
    public function index()
    {
        abort_unless(ConsumoPlantillaService::activo(), 404);

        return view('addon-inventario::consumo-plantilla');
    }

    /** #2495 — tipos de orden de Talento y artículos para los selectores de la pantalla. */
    public function opciones()
    {
        abort_unless(ConsumoPlantillaService::activo(), 404);

        return response()->json([
            'puede_editar' => (bool) auth()->user()->can('inventory_item_edit_inventory_item'),
            'tipos' => TalentoWorkOrderType::where('active', true)->orderBy('name')->get(['id', 'name']),
            'articulos' => InventoryItem::orderBy('name')->get(['id', 'name', 'unidad']),
        ]);
    }

    public function ver(int $tipo)
    {
        return response()->json(['activo' => ConsumoPlantillaService::activo(), 'filas' => app(ConsumoPlantillaService::class)->plantilla($tipo)]);
    }

    public function guardar(Request $r, int $tipo)
    {
        $d = $r->validate([
            'filas' => 'present|array|max:50',
            'filas.*.inventory_item_id' => 'required|integer|exists:inventory_items,id|distinct',
            'filas.*.cantidad' => 'required|numeric|min:0|max:99999',
            'filas.*.unidad' => 'nullable|in:pieza,metro',
        ]);
        app(ConsumoPlantillaService::class)->guardarPlantilla($tipo, $d['filas']);

        return response()->json(['success' => true, 'filas' => app(ConsumoPlantillaService::class)->plantilla($tipo)]);
    }
}
