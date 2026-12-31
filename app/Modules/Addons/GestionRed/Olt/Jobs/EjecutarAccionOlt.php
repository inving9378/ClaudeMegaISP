<?php

namespace App\Modules\Addons\GestionRed\Olt\Jobs;

use App\Modules\Addons\GestionRed\Models\OltAccion;
use App\Modules\Addons\GestionRed\Olt\ServicioOlt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EjecutarAccionOlt implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;
    public int $timeout = 60;

    public function __construct(public readonly int $accionId)
    {
        $this->tries = (int) config('olts.acciones.intentos', 3);
    }

    public function backoff(): array
    {
        return config('olts.acciones.espera_segundos', [30, 120]);
    }

    public function handle(ServicioOlt $servicio): void
    {
        $accion = OltAccion::find($this->accionId);
        if (! $accion || $accion->estado !== OltAccion::PENDIENTE) {
            return;
        }

        $resultado = $servicio->ejecutarAccion($accion);

        // Sigue pendiente = fallo reintentable: la excepción devuelve el trabajo a la cola.
        if (! $resultado->ok && $accion->estado === OltAccion::PENDIENTE) {
            throw new \RuntimeException("Acción OLT #{$accion->id}: {$resultado->mensaje}");
        }
    }

    public function failed(\Throwable $e): void
    {
        OltAccion::whereKey($this->accionId)
            ->where('estado', OltAccion::PENDIENTE)
            ->update(['estado' => OltAccion::FALLIDA, 'mensaje' => $e->getMessage()]);
    }
}
