<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\OrdenDesdeMapaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** #3095 — lo que la ficha del elemento y el alta de órdenes leen del flujo Proyectos→Red. */
class OrdenDesdeMapaController extends Controller
{
    public function ficha(int $id, OrdenDesdeMapaService $ordenes): JsonResponse
    {
        $layer = MapaRedLayer::without('service_box')->findOrFail($id);
        $puede = auth()->user()->can(OrdenDesdeMapaService::PERMISO)
            && $layer->classification === 'project' && $layer->dialog !== 'client';

        return response()->json([
            'ordenes' => $ordenes->ordenesDe($id),
            'puede_generar' => $puede,
            'disponibles' => $puede ? $ordenes->disponiblesJunto($layer) : [],
        ]);
    }

    /** GET ?ids=1,2 — los nombres que muestra el formulario de «Nueva orden», o por qué no se puede. */
    public function elementos(Request $request, OrdenDesdeMapaService $ordenes): JsonResponse
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
        if (! $ids || count($ids) > 50) {
            return response()->json(['error' => 'Elige de 1 a 50 elementos.'], 422);
        }
        $layers = $ordenes->validar($ids);
        if (is_string($layers)) {
            return response()->json(['error' => $layers], 422);
        }

        return response()->json(['elementos' => $layers->map(fn ($l) => ['id' => $l->id, 'nombre' => $ordenes->nombre($l)])->values()]);
    }
}
