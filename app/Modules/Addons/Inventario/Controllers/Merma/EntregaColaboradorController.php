<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\EntregaColaboradorService as Svc;
use Illuminate\Http\Request;

/**
 * #2537 — Entregar a un colaborador con confirmación de recibido. Extiende las entregas de #2487.
 * Detrás de config('inventario.entregas_colaborador.activo') (apagada → 404).
 * Endpoints del colaborador (para el panel del portal de Talento, otro item): mias, aceptar, rechazar.
 */
class EntregaColaboradorController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($req, $next) {
            abort_unless(Svc::activo(), 404, 'Entrega a colaborador no habilitada.');

            return $next($req);
        });
    }

    public function index()
    {
        return view('addon-inventario::entregas-colaborador', ['formas' => Svc::FORMAS, 'estadosArticulo' => Svc::ESTADOS_ARTICULO]);
    }

    public function datos(Request $r, Svc $s)
    {
        $u = auth()->user();

        return response()->json($s->listar($r->only(['estado', 'almacen', 'colaborador', 'folio']), (int) $r->input('pagina', 1)) + [
            'puede_crear' => (bool) $u->can('inventory_movement_add_inventory_movement'),
            'mias' => $s->misPendientes((int) $u->id),
        ]);
    }

    public function opciones()
    {
        return response()->json([
            'almacenes' => \App\Models\InventoryStore::orderBy('name')->get(['id', 'name']),
            // Personal: usuarios con algún rol distinto de «client» (las cuentas de clientes no reciben material).
            'colaboradores' => \App\Models\User::whereHas('roles', fn ($q) => $q->where('name', '!=', 'client'))
                ->orderBy('name')->get(['id', 'name', 'father_last_name'])
                ->map(fn ($u) => ['id' => $u->id, 'nombre' => trim($u->name . ' ' . $u->father_last_name)])->values(),
            'articulos' => \App\Models\InventoryItem::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function crear(Request $r, Svc $s)
    {
        abort_unless(auth()->user()->can('inventory_movement_add_inventory_movement'), 403);
        $v = $r->validate([
            'almacen_id' => 'required|integer', 'colaborador_id' => 'required|integer', 'nota' => 'nullable|string|max:500',
            'lineas' => 'required|array|min:1|max:100',
            'lineas.*.inventory_item_id' => 'required|integer', 'lineas.*.cantidad' => 'required|numeric|gt:0',
            'lineas.*.forma' => 'required|in:' . implode(',', array_keys(Svc::FORMAS)),
            'lineas.*.estado_articulo' => 'nullable|in:' . implode(',', array_keys(Svc::ESTADOS_ARTICULO)),
            'lineas.*.regreso_at' => 'nullable|date',
        ]);
        $id = $s->entregar($v['almacen_id'], $v['colaborador_id'], $v['lineas'], auth()->user(), $v['nota'] ?? null);

        return response()->json(['success' => true, 'id' => $id, 'folio' => $s->detalle($id)['folio'] ?? null]);
    }

    /** (b) Confirmación en el almacén con el código del colaborador. */
    public function codigo($id, Request $r, Svc $s)
    {
        $v = $r->validate(['codigo' => 'required|string|max:10']);
        $s->aceptarConCodigo((int) $id, $v['codigo'], auth()->user());

        return response()->json(['success' => true]);
    }

    /** (c) Excepción autorizada por el responsable. */
    public function excepcion($id, Request $r, Svc $s)
    {
        $v = $r->validate(['motivo' => 'required|string|max:500']);
        $s->aceptarPorExcepcion((int) $id, $v['motivo'], auth()->user());

        return response()->json(['success' => true]);
    }

    public function cancelar($id, Svc $s)
    {
        $s->cancelar((int) $id, auth()->user());

        return response()->json(['success' => true]);
    }

    /** Portal del colaborador: lo que tiene por confirmar. */
    public function mias(Svc $s)
    {
        return response()->json(['entregas' => $s->misPendientes((int) auth()->id())]);
    }

    /** (a) Portal del colaborador: aceptar de recibido. */
    public function aceptar($id, Svc $s)
    {
        $s->aceptarPorColaborador((int) $id, auth()->user());

        return response()->json(['success' => true]);
    }

    /** Portal del colaborador: rechazar con motivo (libera el apartado). */
    public function rechazar($id, Request $r, Svc $s)
    {
        $v = $r->validate(['motivo' => 'required|string|max:500']);
        $s->rechazar((int) $id, $v['motivo'], auth()->user());

        return response()->json(['success' => true]);
    }
}
