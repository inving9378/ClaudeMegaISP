<?php

namespace App\Modules\Addons\Roadmap\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Roadmap\Services\ColaCircuitoService;
use App\Modules\Addons\Roadmap\Services\CuotaPlanService;
use Illuminate\Support\Carbon;
use App\Modules\Addons\Roadmap\Services\RitmoCircuitoService;
use Illuminate\Http\JsonResponse;

/**
 * Limpieza de la Hoja de ruta — «Cola: N tomables · M bloqueados (por qué) · K en curso» en la Torre,
 * con el ritmo vigente y lo que solo Irving puede destrabar. Misma cola que el despachador y Jarvis.
 */
class TorreColaController extends Controller
{
    public function __invoke(ColaCircuitoService $cola, RitmoCircuitoService $ritmo, CuotaPlanService $cuota): JsonResponse
    {
        $this->authorize('roadmap_view');

        $r = $ritmo->ultimo() ?? $ritmo->limite();
        $c = $cuota->leer();

        return response()->json([
            'ok'    => true,
            'cola'  => $cola->resumenGuardado(),
            'ritmo' => $r,
            'cuota' => $c,
            // Aditivo (#1896): campos planos para la Torre, sin tocar la lógica del ritmo.
            'ritmo_detalle' => [
                'motivo'      => $r['motivo'] ?? null,
                'porcentaje'  => $r['semana'] ?? null,
                'medido_hora' => isset($c['medido_at']) ? Carbon::parse($c['medido_at'])->setTimezone(config('app.timezone'))->format('H:i') : null,
            ],
        ]);
    }
}
