<?php

namespace App\Modules\Addons\Inventario\Controllers\Merma;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Inventario\Services\ReporteSemanalAlmacenService as Svc;
use Illuminate\Http\Request;

/** #2376 — vista previa del reporte semanal por almacén. Solo lectura salvo los ajustes. En dev nunca envía. */
class ReporteSemanalController extends Controller
{
    public function index()
    {
        return view('addon-inventario::reporte-semanal');
    }

    public function datos(Request $r, Svc $svc)
    {
        $r->validate(['desde' => 'nullable|date', 'hasta' => 'nullable|date']);
        [$d, $h] = Svc::semanaPasada();
        $d = $r->input('desde', $d);
        $h = $r->input('hasta', $h);

        return response()->json([
            'ajustes' => $svc->ajustes(),
            'puede_editar' => (bool) auth()->user()->can('inventory_store_edit_inventory_store'),
            'envio_real' => (bool) config('inventario.reporte_semanal_envio_real'),
            'reportes' => $svc->almacenesDe(auth()->user())->map(fn ($s) => $svc->reporteAlmacen($s, $d, $h))->values(),
        ]);
    }

    public function guardar(Request $r, Svc $svc)
    {
        $v = $r->validate(['activo' => 'required|boolean', 'dia' => 'required|integer|between:1,7', 'hora' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/']]);

        return response()->json(['ajustes' => $svc->guardarAjustes($v)]);
    }
}
