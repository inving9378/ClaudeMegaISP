<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\CajaServicioService;
use App\Modules\Addons\MapaRed\Support\ConflictoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #1696 (Caja de servicio · S1) — API del modelo de la caja. Lectura: GET modelo y troncales cercanas. Escritura: una
 * acción por URL (`POST /cajas/{id}/acciones/{accion}`), cada una con su permiso de la tabla de PermisoCaja
 * (config/route_permission.php) y el candado `mapa_red.escribe:caja-servicio`. Cada acción responde con el modelo
 * actualizado; una regla violada (destino ocupado, capacidad…) responde 422 con un mensaje claro.
 */
class CajaServicioController extends Controller
{
    public function __construct(private CajaServicioService $servicio)
    {
    }

    public function modelo(int $layerId): JsonResponse
    {
        return $this->responder(fn () => $this->servicio->modelo($layerId));
    }

    public function troncalesCercanas(Request $request, int $layerId): JsonResponse
    {
        $radio = min(1000, max(10, (float) $request->query('radio_m', 150)));

        return $this->responder(function () use ($layerId, $radio) {
            $this->servicio->caja($layerId);

            return ['radio_m' => $radio, 'troncales' => $this->servicio->troncalesCercanas($layerId, $radio)];
        });
    }

    public function accion(Request $request, int $layerId, string $accion): JsonResponse
    {
        abort_unless(\App\Modules\Addons\MapaRed\Support\PermisoCaja::puede($request->user(), \App\Modules\Addons\MapaRed\Support\PermisoCaja::ACCIONES[$accion] ?? ''), 403, \App\Modules\Addons\MapaRed\Support\PermisoCaja::MENSAJE);
        return $this->responder(fn () => $this->servicio->ejecutar($accion, $layerId, $request->all()));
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
