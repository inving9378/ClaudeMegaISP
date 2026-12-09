<?php

namespace App\Modules\Addons\Inventario\Controllers\Conteo;

use App\Http\Controllers\Controller;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Models\InventoryCount;
use App\Modules\Addons\Inventario\Services\ConteoFisicoService;
use Illuminate\Http\Request;

/** #2485 — conteo físico cíclico. Permisos de movimientos (ver / agregar); aprobar exige además ser responsable. */
class ConteoFisicoController extends Controller
{
    private function svc(): ConteoFisicoService
    {
        abort_unless(ConteoFisicoService::activo(), 404);

        return new ConteoFisicoService;
    }

    public function index()
    {
        abort_unless(ConteoFisicoService::activo(), 404);

        return view('addon-inventario::conteos');
    }

    public function datos(Request $r)
    {
        $r->validate(['desde' => 'nullable|date', 'hasta' => 'nullable|date']);

        return response()->json(['conteos' => $this->svc()->historial($r->input('desde'), $r->input('hasta'))]);
    }

    public function opciones()
    {
        $this->svc();

        return response()->json([
            'almacenes' => InventoryStore::orderBy('name')->get(['id', 'name']),
            'tecnicos' => User::whereIn('id', \App\Models\InventoryItemStock::where('modelable_type', User::class)->pluck('modelable_id'))
                ->orderBy('name')->get(['id', 'name', 'father_last_name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->name . ' ' . $u->father_last_name)])->values(),
        ]);
    }

    public function sugerencias(Request $r)
    {
        $r->validate(['tipo' => 'required|in:almacen,tecnico', 'id' => 'required|integer']);

        return response()->json(['sugerencias' => $this->svc()->sugerencias($r->input('tipo'), (int) $r->input('id'))]);
    }

    public function show($id)
    {
        $s = $this->svc();
        $c = InventoryCount::findOrFail($id);

        return response()->json($s->detalle($c) + ['puede_aprobar' => $s->puedeAprobar($c, auth()->user())]);
    }

    public function crear(Request $r)
    {
        $s = $this->svc();
        $d = $r->validate(['tipo' => 'required|in:almacen,tecnico', 'id' => 'required|integer', 'ciego' => 'nullable|boolean',
            'articulos' => 'nullable|array', 'articulos.*' => 'integer', 'notas' => 'nullable|string|max:1000']);
        $c = $s->abrir($d['tipo'], (int) $d['id'], (bool) ($d['ciego'] ?? false), $d['articulos'] ?? null, $d['notas'] ?? null, auth()->id());

        return response()->json(['id' => $c->id]);
    }

    public function capturar(Request $r, $id)
    {
        $s = $this->svc();
        $d = $r->validate(['lineas' => 'required|array', 'lineas.*.line_id' => 'required|integer', 'lineas.*.counted' => 'nullable|integer|min:0', 'lineas.*.notas' => 'nullable|string|max:500']);
        $s->capturar(InventoryCount::findOrFail($id), $d['lineas']);

        return response()->json(['ok' => true]);
    }

    public function cerrar($id)
    {
        $s = $this->svc();
        $s->cerrar(InventoryCount::findOrFail($id), auth()->id());

        return response()->json(['ok' => true]);
    }

    public function cancelar($id)
    {
        $s = $this->svc();
        $s->cancelar(InventoryCount::findOrFail($id));

        return response()->json(['ok' => true]);
    }

    public function aprobar($id)
    {
        $s = $this->svc();
        $c = InventoryCount::findOrFail($id);
        abort_unless($s->puedeAprobar($c, auth()->user()), 403, 'Solo el responsable del almacén (distinto de quien contó) aprueba el ajuste.');
        $s->aprobar($c, auth()->id());

        return response()->json(['ok' => true]);
    }

    public function revertir($id)
    {
        $s = $this->svc();
        $c = InventoryCount::findOrFail($id);
        abort_unless($s->puedeAprobar($c, auth()->user()), 403, 'Solo el responsable del almacén (distinto de quien contó) revierte el ajuste.');
        $s->revertir($c, auth()->id());

        return response()->json(['ok' => true]);
    }
}
