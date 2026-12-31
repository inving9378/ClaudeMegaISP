<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Jobs\Control\AuditarSaludCircuitoJob;
use Illuminate\Console\Command;

/**
 * Control 5.a-2 (#3458). Disparo MANUAL de la auditoría de salud del circuito (solo lectura).
 *   php artisan circuito:control-salud          → encola el job en la cola `default`
 *   php artisan circuito:control-salud --ahora  → lo corre en línea e imprime el resumen
 */
class ControlSaludCommand extends Command
{
    protected $signature = 'circuito:control-salud {--ahora : Correr en línea en vez de encolar}';
    protected $description = 'Audita la salud del circuito (colas, fallidos, ramas, items) en solo lectura; reporte redactado en storage';

    public function handle(): int
    {
        if ($this->option('ahora')) {
            AuditarSaludCircuitoJob::dispatchSync();
            $this->info('Reporte: storage/app/' . AuditarSaludCircuitoJob::RUTA);

            return self::SUCCESS;
        }
        AuditarSaludCircuitoJob::dispatch();
        $this->info('Job encolado en la cola default.');

        return self::SUCCESS;
    }
}
