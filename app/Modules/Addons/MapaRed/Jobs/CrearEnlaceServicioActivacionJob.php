<?php

namespace App\Modules\Addons\MapaRed\Jobs;

use App\Models\ClientInternetService;
use App\Modules\Addons\MapaRed\Services\EnlaceServicioService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * M6 Fase 2 (item #1300) — al activar un servicio de internet, intenta crear el drop
 * (enlace cliente ↔ puerto de NAP) con EnlaceServicioService. Detrás de
 * config('mapared.auto_drop_enabled') (APAGADO por default). Nunca lanza: todo fallo
 * o caso de negocio se registra en el log `mapared_auto_drop` y NO bloquea la activación.
 */
class CrearEnlaceServicioActivacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $clientInternetServiceId)
    {
    }

    public function handle(EnlaceServicioService $servicio): void
    {
        if (! config('mapared.auto_drop_enabled')) {
            return;
        }

        try {
            $svc = ClientInternetService::find($this->clientInternetServiceId);
            if (! $svc) {
                return;
            }

            $caja = $this->resolverCaja($svc);
            $ontSerie = $this->resolverOntSerie($svc);
            $nombre = (string) ($svc->client_name ?: $svc->user);

            $r = $servicio->crear($nombre, $ontSerie, null, $caja);
            Log::channel('single')->info('[mapared.auto_drop] servicio #' . $svc->id . ' cliente "' . $nombre . '": '
                . ($r['ok'] ? ($r['creado'] ? 'drop creado' : 'ya existía') : 'sin drop (' . $r['motivo'] . ')'));
        } catch (\Throwable $e) {
            Log::channel('single')->warning('[mapared.auto_drop] fallo servicio #' . $this->clientInternetServiceId . ': ' . $e->getMessage());
        }
    }

    /**
     * De dónde sale la caja del cliente: HOY no existe ese dato en el sistema (el servicio solo
     * trae `sitio_id`, sin vínculo a caja NAP). Devuelve null → el servicio reporta `sin_caja`.
     * Punto único de extensión cuando se defina la fuente (['type'=>class,'id'=>int]).
     */
    protected function resolverCaja(ClientInternetService $svc): ?array
    {
        return null;
    }

    /** Serie de ONT: tampoco hay fuente hoy; se deja vacía hasta definirla. */
    protected function resolverOntSerie(ClientInternetService $svc): string
    {
        return '';
    }
}
