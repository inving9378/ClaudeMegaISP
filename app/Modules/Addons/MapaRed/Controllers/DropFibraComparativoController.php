<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use App\Modules\Addons\MapaRed\Services\MetrosSugeridosDropService;
use Illuminate\Http\JsonResponse;

/**
 * #2431 (drop B2 de #2425) — comparativo SOLO LECTURA de fibra habilitada vs usada por drop.
 * Habilitada = metros descontados de inventario (`fibra_descontada_m`, #2430); usada = `longitud_m` del
 * drop (#2428). Diferencia = habilitada − usada (negativa: se usó más de lo descontado).
 */
class DropFibraComparativoController extends Controller
{
    public function index(): JsonResponse
    {
        $svc = new MetrosSugeridosDropService;
        $drops = MapaRedDrop::query()->orderBy('id')->get()->map(function (MapaRedDrop $d) use ($svc) {
            $usada = $d->longitud_m !== null ? round((float) $d->longitud_m, 2) : null;
            $hab = $d->fibra_descontada_m !== null ? (int) $d->fibra_descontada_m : null;

            $sug = $svc->paraDrop($d);

            return [
                'drop_id' => $d->id,
                'enlace_servicio_id' => $d->enlace_servicio_id,
                'habilitada_m' => $hab,
                'usada_m' => $usada,
                'diferencia_m' => ($hab !== null && $usada !== null) ? round($hab - $usada, 2) : null,
                'sugerida_m' => $sug,
                'diferencia_sugerida_m' => ($hab !== null && $sug !== null) ? round($hab - $sug, 2) : null,
            ];
        })->values();

        return response()->json([
            'drops' => $drops,
            'totales' => [
                'drops' => $drops->count(),
                'habilitada_m' => (int) $drops->sum('habilitada_m'),
                'usada_m' => round((float) $drops->sum('usada_m'), 2),
                'sin_descontar' => $drops->whereNull('habilitada_m')->count(),
            ],
        ]);
    }
}
