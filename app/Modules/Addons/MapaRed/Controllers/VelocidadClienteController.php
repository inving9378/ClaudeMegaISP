<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Red\VelocidadCliente;
use Illuminate\Http\JsonResponse;

/**
 * 16-dic-2026 (pedido de Irving): la velocidad del cliente en su caja — la de su plan y, con «Medir ahora», lo que pasa
 * por su línea leído de su MikroTik. Solo lectura; la lógica vive en App\Support\Red\VelocidadCliente (la comparte la
 * OLT). {clientId} es el número de cliente de la ficha (el de la tarjeta).
 */
class VelocidadClienteController extends Controller
{
    public function show(int $clientId, VelocidadCliente $velocidad): JsonResponse
    {
        return response()->json($velocidad->resumen($clientId));
    }

    public function medir(int $clientId, VelocidadCliente $velocidad): JsonResponse
    {
        $r = $velocidad->enVivo($clientId);
        $codigo = $r['status_code'] ?? 200;
        unset($r['status_code']);

        return response()->json($r, $codigo);
    }
}
