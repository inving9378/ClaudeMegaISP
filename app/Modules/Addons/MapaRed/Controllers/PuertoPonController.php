<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevicePort;
use App\Modules\Addons\MapaRed\Services\PuertoPonResumenService;

/** Item #1447 (M4 F1b) — resumen de un puerto PON de la OLT (solo lectura). */
class PuertoPonController extends Controller
{
    public function __construct(private PuertoPonResumenService $servicio)
    {
    }

    public function show(int $id)
    {
        if (! MapaRedDevicePort::whereKey($id)->exists()) {
            return response()->json(['message' => 'Puerto no encontrado.'], 404);
        }

        return response()->json($this->servicio->resumir($id));
    }
}
