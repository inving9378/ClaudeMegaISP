<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Exports\MermaTecnicoExport;
use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\CostoUnitarioService;
use App\Modules\Addons\Inventario\Services\MermaTecnicoService;
use App\Modules\Addons\Inventario\Services\ValorInventarioService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** #2449 — «Merma por técnico»: solo lectura. Permiso de la pantalla de movimientos (sin permiso nuevo). */
class MermaTecnicoController extends Controller
{
    private function filas(Request $r): array
    {
        $r->validate(['desde' => 'nullable|date', 'hasta' => 'nullable|date', 'tecnico' => 'nullable|integer', 'articulo' => 'nullable|integer']);

        return (new MermaTecnicoService)->reporte($r->input('desde'), $r->input('hasta'),
            $r->filled('tecnico') ? (int) $r->input('tecnico') : null, $r->filled('articulo') ? (int) $r->input('articulo') : null);
    }

    public function index()
    {
        return view('addon-inventario::merma-tecnico');
    }

    public function datos(Request $r)
    {
        return response()->json(['filas' => $this->filas($r)]);
    }

    /** #2451 — opciones de los selectores: técnicos y artículos que aparecen en movimientos con un usuario. */
    public function opciones()
    {
        $m = fn () => \App\Models\InventoryMovement::query()->where('status', 'accepted');
        $uids = $m()->where('movementable_to_type', \App\Models\User::class)->pluck('movementable_to_id')
            ->merge($m()->where('movementable_from_type', \App\Models\User::class)->pluck('movementable_from_id'))->unique()->filter()->values();
        $iids = $m()->where(fn ($q) => $q->where('movementable_to_type', \App\Models\User::class)->orWhere('movementable_from_type', \App\Models\User::class))
            ->pluck('inventory_item_id')->unique()->filter()->values();

        return response()->json([
            'tecnicos' => \App\Models\User::whereIn('id', $uids)->orderBy('name')->get(['id', 'name', 'father_last_name'])
                ->map(fn ($u) => ['id' => $u->id, 'nombre' => trim($u->name . ' ' . $u->father_last_name)])->values(),
            'articulos' => \App\Models\InventoryItem::whereIn('id', $iids)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($i) => ['id' => $i->id, 'nombre' => $i->name])->values(),
        ]);
    }

    /** #2493 — valor en pesos (almacén, técnico) y merma valuada. Clave apagada → 404; sin inventario.ver_costos → 403. */
    public function valor(Request $r)
    {
        abort_unless(CostoUnitarioService::habilitado(), 404);
        abort_unless($r->user() && $r->user()->can('inventario.ver_costos'), 403);
        $r->validate(['desde' => 'nullable|date', 'hasta' => 'nullable|date', 'tecnico' => 'nullable|integer']);
        $v = new ValorInventarioService;

        return response()->json($v->valor() + ['merma' => $v->merma($r->input('desde'), $r->input('hasta'), $r->filled('tecnico') ? (int) $r->input('tecnico') : null)]);
    }

    public function exportar(Request $r)
    {
        return Excel::download(new MermaTecnicoExport($this->filas($r)), 'merma-por-tecnico.xlsx');
    }
}
