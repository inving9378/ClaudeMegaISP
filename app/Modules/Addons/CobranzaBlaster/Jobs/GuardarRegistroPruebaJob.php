<?php

namespace App\Modules\Addons\CobranzaBlaster\Jobs;

use App\Modules\Addons\CobranzaBlaster\Services\RegistroLlamada;
use App\Modules\Core\Voice\HistorialSip;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Con un worker de colas, guarda el registro de las llamadas de prueba del Sandbox en cuanto terminan, aunque nadie
 * tenga abierta la pantalla. No espera ocupando el worker: si falta alguna, vuelve en unos segundos.
 *
 * Es solo uno de los que guardan (RegistroLlamada::guardarPendientes): con la cola «sync» de producción corre antes de
 * marcar y no encuentra nada terminado; ahí guardan la pantalla del Sandbox y el cron de cada minuto (21-dic).
 */
class GuardarRegistroPruebaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const CADA = 4;

    public int $timeout = 60;

    public int $maxExceptions = 2;

    /** @param  int  $desde  hora unix de la prueba */
    public function __construct(public int $desde)
    {
        $this->onQueue('cobranza');
    }

    public function retryUntil(): \DateTimeInterface
    {
        // Hasta que se le vence la grabación a la prueba: así failed() la puede apagar.
        return \Carbon\Carbon::createFromTimestamp($this->desde + RegistroLlamada::SEGUNDOS_GRABANDO + 60);
    }

    public function handle(RegistroLlamada $registro): void
    {
        if ($registro->guardarPendientes()) {
            $this->release(self::CADA);
        }
    }

    public function failed(?\Throwable $e): void
    {
        // Lo que falte lo guardan la pantalla o el cron. La grabación vencida se apaga aquí: dev no corre el cron.
        Log::warning('Sandbox: no se pudo guardar el registro de la prueba' . ($e ? ": {$e->getMessage()}" : '.'));
        rescue(fn () => app(HistorialSip::class)->apagarSiVencio(), report: false);
    }
}
