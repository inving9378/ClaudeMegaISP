<?php

namespace App\Console\Commands\Active;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * #4415 — Alerta de disco: avisa en el log (canal por defecto, nivel critical) cuando el
 * uso de la partición pasa del umbral. Solo lectura; no borra nada.
 */
class AlertaDiscoCommand extends Command
{
    protected $signature = 'disco:alerta {--umbral=90 : porcentaje de uso a partir del cual alerta} {--ruta=/ : ruta a medir}';

    protected $description = 'Alerta (log + exit 1) si el uso de disco supera el umbral (por defecto 90%)';

    public function handle(): int
    {
        $ruta = (string) $this->option('ruta');
        $total = @disk_total_space($ruta);
        $libre = @disk_free_space($ruta);
        if (! $total || $libre === false) {
            $this->error("No se pudo medir el disco en {$ruta}");

            return 2;
        }
        $uso = round((1 - $libre / $total) * 100, 1);
        $umbral = (float) $this->option('umbral');
        $this->line("Disco {$ruta}: {$uso}% usado (umbral {$umbral}%)");
        if ($uso > $umbral) {
            Log::critical("ALERTA DISCO: {$ruta} al {$uso}% (umbral {$umbral}%). Libera worktrees viejos, capturas y artefactos regenerables.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
