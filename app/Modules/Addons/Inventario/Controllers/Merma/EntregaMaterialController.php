<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\EntregaMaterialService as Svc;
use App\Modules\Addons\Inventario\Services\PersonalInventarioService;
use Illuminate\Http\Request;

/** #2487 — entregas/devoluciones con folio y confirmación. Detrás de config('inventario.entregas_habilitado'). */
class EntregaMaterialController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($req, $next) {
            abort_unless(Svc::habilitado(), 404, 'Entregas de material no habilitadas.');

            return $next($req);
        });
    }

    public function index()
    {
        return view('addon-inventario::entregas');
    }

    public function datos(Request $r, Svc $s)
    {
        $t = $r->filled('tecnico') ? (int) $r->input('tecnico') : null;
        $verCanceladas = (bool) auth()->user()->can(Svc::PERMISO_VER_CANCELADAS);
        // #2607: las canceladas solo las ve quien audita Inventario.
        abort_if($r->input('estado') === 'cancelada' && ! $verCanceladas, 403);

        return response()->json(['entregas' => $s->lista($t, $r->input('estado')), 'custodia' => $s->custodia($t),
            'yo' => auth()->id(), 'puede_crear' => (bool) auth()->user()->can('inventory_movement_add_inventory_movement'),
            'puede_ver_canceladas' => $verCanceladas]);
    }

    public function opciones()
    {
        return response()->json([
            'almacenes' => \App\Models\InventoryStore::orderBy('name')->get(['id', 'name']),
            // #2606: solo personal activo (antes listaba todas las cuentas, clientes incluidos).
            'tecnicos' => app(PersonalInventarioService::class)->opciones(),
            'articulos' => \App\Models\InventoryItem::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** #2616: disponible por artículo para el aviso de colores (solo lectura; misma fórmula que valida crear()). */
    public function disponibles(Request $r, Svc $s)
    {
        abort_unless(auth()->user()->can('inventory_movement_add_inventory_movement'), 403);
        $v = $r->validate(['tipo' => 'required|in:ENT,DEV', 'almacen_id' => 'required|integer', 'tecnico_id' => 'nullable|integer']);

        return response()->json(['disponibles' => (object) $s->disponibles($v['tipo'], (int) $v['almacen_id'], isset($v['tecnico_id']) ? (int) $v['tecnico_id'] : null)]);
    }

    public function crear(Request $r, Svc $s)
    {
        abort_unless(auth()->user()->can('inventory_movement_add_inventory_movement'), 403);
        $v = $r->validate(['tipo' => 'required|in:ENT,DEV', 'almacen_id' => 'required|integer',
            'tecnico_id' => ['required', 'integer', function ($attr, $val, $fail) {
                // #2606: entrega y devolución solo con personal activo; no se confía en el selector.
                if (! app(PersonalInventarioService::class)->esPersonalActivo((int) $val)) {
                    $fail('El técnico elegido no es personal activo (administrador o ficha activa en Talento).');
                }
            }],
            'nota' => 'nullable|string|max:500', 'lineas' => 'required|array|min:1',
            'lineas.*.inventory_item_id' => 'required|integer', 'lineas.*.cantidad' => 'required|numeric|gt:0']);
        $id = $s->crear($v['tipo'], $v['almacen_id'], $v['tecnico_id'], $v['lineas'], auth()->user(), $v['nota'] ?? null);

        return response()->json(['success' => true, 'entrega' => $s->detalle($id)]);
    }

    public function aceptar($id, Svc $s)
    {
        $s->aceptar((int) $id, auth()->user());

        return response()->json(['success' => true, 'entrega' => $s->detalle((int) $id)]);
    }

    public function diferencia($id, Request $r, Svc $s)
    {
        $v = $r->validate(['nota' => 'required|string|max:500']);
        $s->reportarDiferencia((int) $id, $v['nota'], auth()->user());

        return response()->json(['success' => true, 'entrega' => $s->detalle((int) $id)]);
    }

    public function cancelar($id, Svc $s)
    {
        $s->cancelar((int) $id, auth()->user());

        return response()->json(['success' => true, 'entrega' => $s->detalle((int) $id)]);
    }

    public function comprobante($id, Svc $s)
    {
        $d = $s->detalle((int) $id);
        // #2607: solo la entrega aceptada tiene comprobante (una cancelada o pendiente no produce documento).
        abort_unless($d && $d['tiene_comprobante'], 404);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('addon-inventario::entrega-comprobante', ['e' => $d]);

        return $pdf->download('comprobante-' . $d['folio'] . '.pdf');
    }
}
