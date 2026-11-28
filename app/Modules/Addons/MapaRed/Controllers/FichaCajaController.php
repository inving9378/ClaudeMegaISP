<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\FichaCajaService;

/** Item #1629 (cajas F-B) — ficha de caja, solo lectura. */
class FichaCajaController extends Controller
{
    public function show(int $layerId, FichaCajaService $svc)
    {
        $r = $svc->ficha($layerId);

        return response()->json($r, $r['existe'] ? 200 : 404);
    }

    /** Item #1651 — esperada vs medida (ONU) por puerto de cliente de la caja. */
    public function esperadaVsReal(int $layerId, \App\Modules\Addons\MapaRed\Services\LuzEsperadaVsRealService $svc)
    {
        $r = $svc->porCaja($layerId);

        return response()->json($r, $r['existe'] ? 200 : 404);
    }
}
