<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\CajasZonaAuditoriaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** #1625 — auditoría de solo lectura del número de caja por zona (conteos e ids, sin datos de clientes). */
class CajasZonaController extends Controller
{
    public function auditar(Request $request, CajasZonaAuditoriaService $svc): JsonResponse
    {
        $site = $request->query('site');

        return response()->json($svc->auditar($site !== null && $site !== '' ? (int) $site : null));
    }
}
