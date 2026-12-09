<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryStore;
use App\Modules\Addons\Inventario\Services\StockMinimoService as Svc;
use Illuminate\Http\Request;

/** #2486 — niveles mínimo/máximo, panel «Por reabastecer» y exportación CSV. Solo sugiere. */
class PorReabastecerController extends Controller
{
    private function apagada()
    {
        return Svc::activo() ? null : response()->json(['message' => 'Alertas de mínimo apagadas.'], 404);
    }

    public function index()
    {
        abort_unless(Svc::activo(), 404);

        return view('addon-inventario::por-reabastecer');
    }

    public function datos(Request $r, Svc $svc)
    {
        if ($x = $this->apagada()) {
            return $x;
        }
        $r->validate(['solo_bajos' => 'nullable|boolean', 'almacen' => 'nullable|integer']);

        return response()->json([
            'puede_editar' => (bool) auth()->user()->can('inventory_store_edit_inventory_store'),
            'filas' => $svc->niveles($r->integer('almacen') ?: null, $r->boolean('solo_bajos')),
            'almacenes' => InventoryStore::orderBy('name')->get(['id', 'name']),
            'articulos' => InventoryItem::orderBy('name')->get(['id', 'name', 'unidad']),
        ]);
    }

    public function guardar(Request $r, Svc $svc)
    {
        if ($x = $this->apagada()) {
            return $x;
        }
        $v = $r->validate([
            'inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'inventory_store_id' => 'required|integer|exists:inventory_stores,id',
            'minimo' => 'required|numeric|min:0',
            'maximo' => 'required|numeric|gte:minimo',
        ]);
        $svc->guardarNivel($v['inventory_item_id'], $v['inventory_store_id'], $v['minimo'], $v['maximo']);
        $svc->revisarYAvisar();

        return response()->json(['ok' => true]);
    }

    public function exportar(Svc $svc)
    {
        abort_unless(Svc::activo(), 404);
        $filas = $svc->niveles(null, true);

        return response()->streamDownload(function () use ($filas) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, ['Artículo', 'Almacén', 'Existencia', 'Mínimo', 'Máximo', 'Unidad', 'Consumo semanal', 'Sugerido']);
            foreach ($filas as $f) {
                fputcsv($o, [$f['articulo'], $f['almacen'], $f['existencia'], $f['minimo'], $f['maximo'], $f['unidad'], $f['consumo_semanal'], $f['sugerido']]);
            }
            fclose($o);
        }, 'por-reabastecer-' . now()->format('Ymd-Hi') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
