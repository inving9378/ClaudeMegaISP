<?php

namespace App\Modules\Addons\Talento\Console;

use App\Modules\Addons\Talento\Services\EncuestaAtencionService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Encuestas de atención de Mostrador (23-nov-2026): cada mañana genera las de los tickets que Mostrador levantó
 * el día anterior (correo o «Por llamar») y cierra las que pasaron sus días sin contestar.
 */
class EncuestasAtencionCommand extends Command
{
    protected $signature   = 'talento:encuestas-atencion {--fecha= : Día de los tickets (Y-m-d); por omisión ayer}';
    protected $description = 'Genera las encuestas de atención de los tickets que levantó Mostrador y cierra las vencidas.';

    public function handle(EncuestaAtencionService $encuestas): int
    {
        $dia = $this->option('fecha') ? Carbon::parse($this->option('fecha')) : now()->subDay();
        $cuenta = $encuestas->generar($dia);
        $cerradas = $encuestas->cerrarVencidas();

        $this->info("Tickets del {$dia->toDateString()}: {$cuenta['correo']} por correo, {$cuenta['llamada']} por llamada, "
            . "{$cuenta['repetido']} ya encuestados en la semana, {$cuenta['no_es_mostrador']} no son de Mostrador. "
            . "Cerradas sin respuesta: {$cerradas}.");

        return self::SUCCESS;
    }
}
