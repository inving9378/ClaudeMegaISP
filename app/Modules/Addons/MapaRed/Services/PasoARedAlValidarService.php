<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Models\User;
use App\Modules\Addons\MapaRed\Models\MapaRedOrdenElemento;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Support\Facades\Log;

/**
 * Item #3096 (F3 de #3084) — al validar una orden, los elementos de mapa ligados a ella
 * (mapared_orden_elementos, estado «vinculado») pasan a Red sin escribir ids a mano.
 *
 * Reusa ConvertirElementoARedService (sus candados de coordenadas, puertos y tendido) y exige
 * el permiso mapa_red.caja.confirmar_paso_red de quien valida. Sin permiso o con un elemento que
 * no pasa los candados, el vínculo se queda «vinculado» (sigue disponible el botón manual de la
 * orden) y la validación de la orden NO se afecta. No revierte nada: el regreso sigue siendo el
 * de ConvertirRedPrincipalController::revertir.
 */
class PasoARedAlValidarService
{
    /** @return array{pasados:int, omitidos:array<int,string>} elemento_id => motivo */
    public function alValidar(string $ordenTipo, int $ordenId, ?User $quien): array
    {
        $resultado = ['pasados' => 0, 'omitidos' => []];
        if (! in_array($ordenTipo, MapaRedOrdenElemento::ORDEN_TIPOS, true)) {
            return $resultado;
        }

        $vinculos = MapaRedOrdenElemento::query()
            ->where('orden_tipo', $ordenTipo)->where('orden_id', $ordenId)
            ->where('elemento_tipo', 'layer')->where('estado', 'vinculado')
            ->get();
        if ($vinculos->isEmpty()) {
            return $resultado;
        }

        if (! $quien || ! PermisoEscritura::puede($quien, [PermisoEscritura::PERMISO_PASO_RED])) {
            foreach ($vinculos as $v) {
                $resultado['omitidos'][(int) $v->elemento_id] = 'sin_permiso';
            }

            return $resultado;
        }

        $servicio = app(ConvertirElementoARedService::class);
        foreach ($vinculos as $v) {
            try {
                $r = $servicio->convertir((int) $v->elemento_id);
            } catch (\Throwable $e) {
                Log::warning('Paso a Red al validar falló', ['orden' => "{$ordenTipo}:{$ordenId}", 'layer' => $v->elemento_id, 'err' => $e->getMessage()]);
                $resultado['omitidos'][(int) $v->elemento_id] = 'error';
                continue;
            }
            if (! $r['ok']) {
                $resultado['omitidos'][(int) $v->elemento_id] = (string) $r['motivo'];
                continue;
            }
            if ($r['cambio']) {
                $v->fill([
                    'estado' => 'convertido',
                    'convertido_por' => $quien->id,
                    'convertido_at' => now(),
                    'estado_previo' => ['classification' => $r['estado_previo']],
                ])->save();
                $resultado['pasados']++;
            }
        }

        return $resultado;
    }
}
