<?php

namespace App\Modules\Addons\Inventario\Controllers\InventoryItem;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\CostoUnitarioService as Svc;
use Illuminate\Http\Request;

/** #2492 — costos unitarios. Detrás de config('inventario.costos_habilitado') y del permiso inventario.ver_costos. */
class CostoUnitarioController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($req, $next) {
            abort_unless(Svc::habilitado(), 404, 'Costos de inventario no habilitados.');
            abort_unless($req->user() && $req->user()->can('inventario.ver_costos'), 403);

            return $next($req);
        });
    }

    public function ver(int $id, Svc $s)
    {
        return response()->json(['vigente' => $s->costoVigenteA($id), 'historial' => $s->historial($id)]);
    }

    /** #2494 — costo de material de una orden de instalación (solo lectura). */
    public function instalacion(int $tareaId, \App\Modules\Addons\Inventario\Services\CostoMaterialInstalacionService $m)
    {
        return response()->json($m->deOrden($tareaId));
    }

    public function guardar(int $id, Request $r, Svc $s)
    {
        $d = $r->validate([
            'costo' => 'required|numeric|min:0|max:99999999',
            'unidad' => 'required|in:pieza,metro',
            'vigente_desde' => 'required|date',
            'motivo' => 'nullable|string|max:200',
        ]);
        abort_unless(\DB::table('inventory_items')->where('id', $id)->exists(), 404);
        $nid = $s->registrar($id, (float) $d['costo'], $d['unidad'], $d['vigente_desde'], $d['motivo'] ?? null, $r->user()->id);

        return response()->json(['ok' => true, 'id' => $nid, 'vigente' => $s->costoVigenteA($id)]);
    }
}
