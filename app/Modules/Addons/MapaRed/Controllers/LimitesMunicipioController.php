<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\LimitesMunicipioService;
use Illuminate\Http\Request;

/** #3196 — capa «Municipios» (solo lectura, mismo permiso mapa_red_view que el resto de /mapa-red/api/**). */
class LimitesMunicipioController extends Controller
{
    public function index(Request $request, LimitesMunicipioService $limites)
    {
        $v = $request->validate([
            'sur' => 'required|numeric|between:-90,90',
            'norte' => 'required|numeric|between:-90,90',
            'oeste' => 'required|numeric|between:-180,180',
            'este' => 'required|numeric|between:-180,180',
            'zoom' => 'required|integer|between:0,24',
        ]);

        return response()->json($limites->enVista((float) $v['sur'], (float) $v['oeste'], (float) $v['norte'], (float) $v['este'], (int) $v['zoom']));
    }
}
