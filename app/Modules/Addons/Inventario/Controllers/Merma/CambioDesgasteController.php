<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\CambioDesgasteService as Svc;
use Illuminate\Http\Request;

/**
 * #2542 (E7 de #2516) — Cambio de herramienta por desgaste. Detrás de config('inventario.cambios_desgaste.activo')
 * (y de entregas_colaborador, por donde sale la nueva); apagada → 404.
 * Endpoints del colaborador (para el panel del portal de Talento): mias, custodia propia y solicitar.
 */
class CambioDesgasteController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($req, $next) {
            abort_unless(Svc::activo(), 404, 'Cambio por desgaste no habilitado.');

            return $next($req);
        });
    }

    public function index()
    {
        return view('addon-inventario::cambios-desgaste', ['estados' => Svc::ESTADOS]);
    }

    public function datos(Request $r, Svc $s)
    {
        $u = auth()->user();

        return response()->json($s->listar($r->only(['estado', 'colaborador', 'folio']), (int) $r->input('pagina', 1)) + [
            'puede_operar' => (bool) $u->can('inventory_movement_add_inventory_movement'),
        ]);
    }

    public function opciones()
    {
        return response()->json([
            'almacenes' => \App\Models\InventoryStore::orderBy('name')->get(['id', 'name']),
            // Personal: usuarios con algún rol distinto de «client» (igual que la entrega a colaborador, #2537).
            'colaboradores' => \App\Models\User::whereHas('roles', fn ($q) => $q->where('name', '!=', 'client'))
                ->orderBy('name')->get(['id', 'name', 'father_last_name'])
                ->map(fn ($u) => ['id' => $u->id, 'nombre' => trim($u->name . ' ' . $u->father_last_name)])->values(),
        ]);
    }

    /** Lo que un colaborador tiene a su cargo (almacén elige qué cambiar). */
    public function custodia(Request $r, Svc $s)
    {
        return response()->json(['articulos' => $s->custodiaDe((int) $r->input('colaborador'))]);
    }

    /** Desde el almacén: registra y procesa el cambio en el mismo acto. */
    public function crear(Request $r, Svc $s)
    {
        abort_unless(auth()->user()->can('inventory_movement_add_inventory_movement'), 403);
        $v = $r->validate(['almacen_id' => 'required|integer', 'colaborador_id' => 'required|integer',
            'inventory_item_id' => 'required|integer', 'cantidad' => 'required|numeric|gt:0', 'motivo' => 'required|string|max:500']);
        $id = $s->cambiarDesdeAlmacen($v['almacen_id'], $v['colaborador_id'], $v['inventory_item_id'], (float) $v['cantidad'], $v['motivo'], auth()->user());

        return response()->json(['success' => true, 'id' => $id]);
    }

    public function procesar($id, Request $r, Svc $s)
    {
        $v = $r->validate(['almacen_id' => 'required|integer']);
        $s->procesar((int) $id, $v['almacen_id'], auth()->user());

        return response()->json(['success' => true]);
    }

    public function rechazar($id, Request $r, Svc $s)
    {
        abort_unless(auth()->user()->can('inventory_movement_add_inventory_movement'), 403);
        $v = $r->validate(['motivo' => 'required|string|max:500']);
        $s->rechazar((int) $id, $v['motivo'], auth()->user());

        return response()->json(['success' => true]);
    }

    /** Portal del colaborador: sus solicitudes y lo que tiene a su cargo. */
    public function mias(Svc $s)
    {
        $uid = (int) auth()->id();

        return response()->json(['cambios' => $s->mias($uid), 'a_cargo' => $s->custodiaDe($uid)]);
    }

    /** Portal del colaborador: «Solicitar cambio por desgaste». */
    public function solicitar(Request $r, Svc $s)
    {
        $v = $r->validate(['inventory_item_id' => 'required|integer', 'cantidad' => 'required|numeric|gt:0', 'motivo' => 'required|string|max:500']);
        $id = $s->solicitar($v['inventory_item_id'], (float) $v['cantidad'], $v['motivo'], auth()->user());

        return response()->json(['success' => true, 'id' => $id]);
    }
}
