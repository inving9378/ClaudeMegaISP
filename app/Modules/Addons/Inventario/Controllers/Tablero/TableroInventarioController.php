<?php

namespace App\Modules\Addons\Inventario\Controllers\Tablero;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\TableroInventarioService as Svc;
use Illuminate\Http\Request;

/** #2517 — Tablero general de inventario (solo lectura). Detrás de inventario.tablero_habilitado: apagada da 404. */
class TableroInventarioController extends Controller
{
    public function index()
    {
        abort_unless(Svc::habilitado(), 404);

        return view('addon-inventario::tablero', [
            'puedeCrearAlmacen' => (bool) auth()->user()->can('inventory_store_add_inventory_store'),
        ]);
    }

    public function datos(Request $r, Svc $svc)
    {
        abort_unless(Svc::habilitado(), 404);
        $r->validate(['almacen' => 'nullable|integer']);

        return response()->json($svc->datos($r->user(), $r->integer('almacen') ?: null));
    }
}
