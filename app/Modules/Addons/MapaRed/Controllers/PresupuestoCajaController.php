<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\PresupuestoCajaService;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #1706 (Caja de servicio · S10) — API del presupuesto óptico. Lectura: mapa_red.caja.presupuesto.view. Capturas:
 * mapa_red.caja.presupuesto.editar (PON, organizador, excepción de puerto, troncal) y mapa_red.caja.declarada.crear (declarada).
 * Candado de escritura `mapa_red.escribe:caja-servicio`; todo con historial en MapaRedHistorial.
 */
class PresupuestoCajaController extends Controller
{
    public function __construct(private PresupuestoCajaService $servicio)
    {
    }

    public function show(int $layerId): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.presupuesto.view'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE); // permiso por acción (ver PermisoCaja::puede)
        return $this->responder(fn () => $this->servicio->presupuesto($layerId));
    }

    public function puertoPon(Request $r, int $portId): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.presupuesto.editar'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE); // permiso por acción (ver PermisoCaja::puede)
        $v = $r->validate(['potencia_dbm' => 'nullable|numeric|between:-10,15']);

        return $this->responder(fn () => $this->servicio->capturarPon($portId, isset($v['potencia_dbm']) ? (float) $v['potencia_dbm'] : null));
    }

    public function organizador(Request $r, int $deviceId): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.presupuesto.editar'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE); // permiso por acción (ver PermisoCaja::puede)
        $v = $r->validate(['frontal_trasera_db' => 'nullable|numeric|between:0,5', 'fusion_pigtail_db' => 'nullable|numeric|between:0,5']);

        return $this->responder(fn () => $this->servicio->organizador($deviceId, $v));
    }

    public function excepcionPuerto(Request $r, int $portId): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.presupuesto.editar'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE); // permiso por acción (ver PermisoCaja::puede)
        $v = $r->validate(['frontal_trasera_db' => 'nullable|numeric|between:0,5', 'fusion_pigtail_db' => 'nullable|numeric|between:0,5', 'motivo' => 'nullable|string|max:255']);

        return $this->responder(fn () => $this->servicio->excepcionPuerto($portId, $v));
    }

    public function troncal(Request $r, int $cableId): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.presupuesto.editar'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE); // permiso por acción (ver PermisoCaja::puede)
        $v = $r->validate(['longitud_manual_m' => 'nullable|numeric|between:0,200000', 'atenuacion_db_km' => 'nullable|numeric|between:0,2']);

        return $this->responder(fn () => $this->servicio->troncal($cableId, $v));
    }

    public function declarar(Request $r, int $layerId): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede(request()->user(), 'mapa_red.caja.declarada.crear'), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE); // permiso por acción (ver PermisoCaja::puede)
        $v = $r->validate(['dbm' => 'required|numeric|between:-40,10', 'nota' => 'nullable|string|max:255']);

        return $this->responder(fn () => $this->servicio->declarar($layerId, (float) $v['dbm'], $v['nota'] ?? null, (int) $r->user()->id));
    }

    private function responder(callable $f): JsonResponse
    {
        try {
            return response()->json($f());
        } catch (ConflictoCaja $e) {
            return response()->json(['message' => $e->getMessage()], $e->http);
        }
    }
}
