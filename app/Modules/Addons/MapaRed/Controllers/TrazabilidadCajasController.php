<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\TrazabilidadCajasService;
use Illuminate\Http\Request;

/** #1809 — zona y puerto de salida de las cajas por lotes (una petición por tanda, nunca por caja). */
class TrazabilidadCajasController extends Controller
{
    public function lote(Request $request, TrazabilidadCajasService $svc)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:'.TrazabilidadCajasService::MAX_IDS,
            'ids.*' => 'integer',
        ]);

        if (! $svc->indiceListo()) {
            dispatch(fn () => $svc->construirIndice())->afterResponse();

            return response()->json(['pendiente' => true, 'cajas' => [], 'resumen' => []]);
        }

        return response()->json($svc->lote($data['ids']));
    }
}
