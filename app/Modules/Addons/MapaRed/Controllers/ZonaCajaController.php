<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\ZonaCajaService;
use Illuminate\Http\Request;

/** #1702 (S7) — «Zona y clientes» de la Caja de servicio. Rutas: ver docs/mapared/caja-servicio.md. */
class ZonaCajaController extends Controller
{
    public function __construct(private ZonaCajaService $servicio)
    {
    }

    public function show(int $layerId)
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.zona.view'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE);
        return response()->json($this->servicio->zona($layerId));
    }

    /** «Ver caja» desde la ficha del cliente (`client_main_information.id`). */
    public function deCliente(int $clienteId)
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.view'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE);
        return response()->json(['cajas' => $this->servicio->cajasDeCliente($clienteId)]);
    }

    public function encender(Request $request, int $layerId)
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.encender.crear'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE);
        $d = $request->validate(['cliente_id' => 'required|integer|min:1']);

        return response()->json($this->servicio->encender($layerId, (int) $d['cliente_id']));
    }
}
