<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\ProyectoActivoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #2534 — proyecto activo del usuario en sesión. Cada usuario solo lee y cambia el suyo
 * (no recibe user_id: siempre es auth()->id()).
 */
class ProyectoActivoController extends Controller
{
    public function __construct(private ProyectoActivoService $servicio)
    {
    }

    public function show(): JsonResponse
    {
        return response()->json(['proyecto' => $this->servicio->describir((int) auth()->id())]);
    }

    public function update(Request $request): JsonResponse
    {
        $userId = (int) auth()->id();
        $this->servicio->fijar($userId, $request->input('proyecto_id'));

        return response()->json(['proyecto' => $this->servicio->describir($userId)]);
    }
}
