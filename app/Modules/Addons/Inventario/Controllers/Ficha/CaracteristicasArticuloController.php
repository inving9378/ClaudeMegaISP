<?php

namespace App\Modules\Addons\Inventario\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Modules\Addons\Inventario\Services\CaracteristicasArticuloService as Svc;
use Illuminate\Http\Request;

/**
 * #2540 — pestaña «Características» de la ficha de artículo. Apagada (clave
 * `inventario.caracteristicas_articulo` o la ficha de #2518) todo responde 404.
 * Sin permiso nuevo: ver = inventory_item_view_inventory_item, cambiar = inventory_item_edit_inventory_item.
 */
class CaracteristicasArticuloController extends Controller
{
    public function __construct(private Svc $svc)
    {
        $this->middleware(function ($request, $next) {
            abort_unless(Svc::habilitada(), 404, 'Características del artículo no habilitadas.');

            return $next($request);
        });
    }

    public function listar(int $id)
    {
        $this->permiso('inventory_item_view_inventory_item');
        $this->existe($id);

        return response()->json($this->svc->listar($id));
    }

    public function agregar(Request $request, int $id)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $this->existe($id);

        return response()->json($this->svc->agregar($id, $this->validar($request)));
    }

    public function editar(Request $request, int $id, int $carId)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $lista = $this->svc->editar($id, $carId, $this->validar($request));
        abort_unless($lista !== null, 404);

        return response()->json($lista);
    }

    public function quitar(int $id, int $carId)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $lista = $this->svc->quitar($id, $carId);
        abort_unless($lista !== null, 404);

        return response()->json($lista);
    }

    public function ordenar(Request $request, int $id)
    {
        $this->permiso('inventory_item_edit_inventory_item');
        $this->existe($id);
        $d = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);

        return response()->json($this->svc->ordenar($id, $d['ids']));
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'clave' => 'required|string|max:100',
            'valor' => 'nullable|string|max:255',
        ], [
            'clave.required' => 'Escribe el nombre de la característica.',
            'clave.max' => 'El nombre puede tener hasta 100 caracteres.',
            'valor.max' => 'El valor puede tener hasta 255 caracteres.',
        ]);
    }

    private function existe(int $id): void
    {
        abort_unless(InventoryItem::whereKey($id)->exists(), 404);
    }

    private function permiso(string $permiso): void
    {
        $u = auth()->user();
        $ok = $u && ($u->isAdmin() || $u->isDevelopment() || $u->isSuperAdmin() || $u->can($permiso));
        abort_unless($ok, 403, 'No tienes permiso para esta acción.');
    }
}
