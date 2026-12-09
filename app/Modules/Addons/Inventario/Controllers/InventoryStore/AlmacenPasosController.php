<?php

namespace App\Modules\Addons\Inventario\Controllers\InventoryStore;

use App\Http\Controllers\Controller;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\AlmacenPasosService as Svc;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * #2536 (E2 de #2516) — Nuevo almacén en tres pasos, edición con los mismos pasos y vista por zonas.
 * Detrás de inventario.almacen_pasos_habilitado: apagada, todas estas rutas dan 404.
 * Permisos de ruta: los mismos de la pantalla de almacenes (add / edit / view), sin permisos nuevos.
 */
class AlmacenPasosController extends Controller
{
    public function nuevo()
    {
        abort_unless(Svc::habilitado(), 404);

        return view('addon-inventario::almacen-pasos', ['almacenId' => null, 'tipos' => Svc::TIPOS, 'niveles' => InventoryStoreMember::NIVELES]);
    }

    public function editar($id)
    {
        abort_unless(Svc::habilitado(), 404);
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeEntrar(auth()->user()), 403);

        return view('addon-inventario::almacen-pasos', ['almacenId' => (int) $store->id, 'tipos' => Svc::TIPOS, 'niveles' => InventoryStoreMember::NIVELES]);
    }

    public function datos($id, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeEntrar(auth()->user()), 403);

        return response()->json($svc->datos($store));
    }

    public function crear(Request $r, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $store = $svc->guardar($this->validar($r));

        return response()->json(['success' => true, 'message' => 'Almacén creado.', 'id' => (int) $store->id]);
    }

    public function actualizar(Request $r, $id, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $store = InventoryStore::findOrFail($id);
        // Igual que «Personas con acceso» (#2374): solo un responsable (o admin) cambia quién entra.
        abort_unless($store->puedeAdministrarMiembros(auth()->user()), 403, 'Solo un responsable del almacén puede editarlo.');
        $svc->guardar($this->validar($r), $store);

        return response()->json(['success' => true, 'message' => 'Almacén actualizado.', 'id' => (int) $store->id]);
    }

    /** Personas que se pueden elegir como responsable o agregar al almacén (misma consulta que member-candidates). */
    public function personas(Request $r)
    {
        abort_unless(Svc::habilitado(), 404);
        $q = User::query()->select('id', 'name', 'father_last_name')->orderBy('name')->limit(30);
        if ($r->filled('q')) {
            $q->where('name', 'like', '%' . $r->input('q') . '%');
        }

        return $q->get()->map(fn ($u) => ['id' => (int) $u->id, 'nombre' => trim($u->name . ' ' . ($u->father_last_name ?? ''))]);
    }

    public function zonas($id)
    {
        abort_unless(Svc::habilitado(), 404);
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeEntrar(auth()->user()), 403);

        return view('addon-inventario::almacen-zonas', [
            'almacen' => $store,
            'puedeEditar' => $store->puedeAdministrarMiembros(auth()->user()) && auth()->user()->can('inventory_store_edit_inventory_store'),
        ]);
    }

    public function zonasDatos(Request $r, $id, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $store = InventoryStore::findOrFail($id);
        abort_unless($store->puedeEntrar(auth()->user()), 403);
        $r->validate(['page' => 'nullable|integer|min:1']);

        return response()->json($svc->vistaZonas($store, $r->integer('page') ?: 1));
    }

    private function validar(Request $r): array
    {
        return $r->validate([
            'name' => 'required|string|max:255',
            'codigo' => 'nullable|string|max:20',
            'tipo' => ['nullable', Rule::in(array_keys(Svc::TIPOS))],
            'telefono' => 'nullable|string|max:30',
            'direccion' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'user_id' => 'required|integer|exists:users,id',
            'miembros' => 'array|max:200',
            'miembros.*.user_id' => 'required|integer|exists:users,id',
            'miembros.*.level' => ['required', Rule::in(InventoryStoreMember::NIVELES)],
            'zonas' => 'array|max:200',
            'zonas.*' => 'nullable|string|max:100',
        ], [
            'name.required' => 'Escribe el nombre del almacén.',
            'user_id.required' => 'Elige al responsable del almacén.',
        ]);
    }
}
