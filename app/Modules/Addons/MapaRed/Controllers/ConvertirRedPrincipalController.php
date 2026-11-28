<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedOrdenElemento;
use App\Modules\Addons\MapaRed\Services\ConvertirElementoARedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Item #1307 — "Pasar a red principal" desde el cierre de una orden (supervisor).
 * Gate: permiso mapared_convertir_red (middleware en routes.php). Registra el vínculo
 * orden↔elemento (#1305) y delega en el servicio idempotente (#1306).
 */
class ConvertirRedPrincipalController extends Controller
{
    public function elementos(string $ordenTipo, int $ordenId): JsonResponse
    {
        if (! in_array($ordenTipo, MapaRedOrdenElemento::ORDEN_TIPOS, true)) {
            return response()->json(['ok' => false, 'motivo' => 'orden_tipo_invalido'], 422);
        }
        $items = MapaRedOrdenElemento::vigentes()
            ->where('orden_tipo', $ordenTipo)->where('orden_id', $ordenId)
            ->where('elemento_tipo', 'layer')
            ->get(['elemento_id', 'estado']);

        return response()->json(['ok' => true, 'elementos' => $items]);
    }

    public function convertir(Request $request, string $ordenTipo, int $ordenId, int $layerId, ConvertirElementoARedService $servicio): JsonResponse
    {
        if (! in_array($ordenTipo, MapaRedOrdenElemento::ORDEN_TIPOS, true)) {
            return response()->json(['ok' => false, 'motivo' => 'orden_tipo_invalido'], 422);
        }

        $vinculo = MapaRedOrdenElemento::vigentes()
            ->where('elemento_tipo', 'layer')->where('elemento_id', $layerId)->first();
        if ($vinculo && ($vinculo->orden_tipo !== $ordenTipo || (int) $vinculo->orden_id !== $ordenId)) {
            return response()->json(['ok' => false, 'motivo' => 'elemento_en_otra_orden'], 409);
        }

        $r = $servicio->convertir($layerId);
        if (! $r['ok']) {
            return response()->json(['ok' => false, 'motivo' => $r['motivo']], 422);
        }

        $vinculo ??= new MapaRedOrdenElemento([
            'orden_tipo' => $ordenTipo, 'orden_id' => $ordenId,
            'elemento_tipo' => 'layer', 'elemento_id' => $layerId,
        ]);
        if ($r['cambio']) {
            $vinculo->fill([
                'estado' => 'convertido',
                'convertido_por' => $request->user()->id,
                'convertido_at' => now(),
                'estado_previo' => ['classification' => $r['estado_previo']],
            ]);
        }
        $vinculo->save();

        return response()->json(['ok' => true, 'cambio' => $r['cambio'], 'estado_previo' => $r['estado_previo']]);
    }

    public function revertir(Request $request, string $ordenTipo, int $ordenId, int $layerId, ConvertirElementoARedService $servicio): JsonResponse
    {
        $vinculo = MapaRedOrdenElemento::vigentes()
            ->where('orden_tipo', $ordenTipo)->where('orden_id', $ordenId)
            ->where('elemento_tipo', 'layer')->where('elemento_id', $layerId)->first();
        if (! $vinculo) {
            return response()->json(['ok' => false, 'motivo' => 'sin_vinculo'], 404);
        }

        $r = $servicio->revertir($layerId);
        if (! $r['ok']) {
            return response()->json(['ok' => false, 'motivo' => $r['motivo']], 422);
        }
        $vinculo->update(['estado' => 'revertido']);

        return response()->json(['ok' => true, 'cambio' => $r['cambio']]);
    }
}
