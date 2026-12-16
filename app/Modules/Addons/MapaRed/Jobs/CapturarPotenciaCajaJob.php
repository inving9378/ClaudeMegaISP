<?php

namespace App\Modules\Addons\MapaRed\Jobs;

use App\Modules\Addons\MapaRed\Services\PotenciaCapturaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/** #3025 — lectura de la caja en segundo plano y guardado de la captura antes/después. */
class CapturarPotenciaCajaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $layerId, public string $tipo, public ?int $userId, public string $token)
    {
    }

    public function handle(PotenciaCapturaService $servicio): void
    {
        $servicio->marcar($this->token, ['estado' => 'leyendo', 'layer_id' => $this->layerId]);
        try {
            $r = $servicio->capturar($this->layerId, $this->tipo, $this->userId);
            $servicio->marcar($this->token, ['estado' => 'listo', 'layer_id' => $this->layerId] + $r);
        } catch (\Throwable $e) {
            Log::warning('[CapturarPotenciaCajaJob] falló', ['layer_id' => $this->layerId, 'error' => $e->getMessage()]);
            $servicio->marcar($this->token, ['estado' => 'error', 'layer_id' => $this->layerId, 'mensaje' => 'No se pudo completar la lectura']);
        }
    }
}
