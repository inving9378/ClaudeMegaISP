<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Console\Command;

/**
 * #3960 — Relanza el slot al instante cuando `vuelta.sh` lo suelta por TOPE de iteraciones.
 *
 * Antes el slot quedaba libre hasta el siguiente ciclo del cron (hasta ~60 s). Ahora `vuelta.sh`
 * llama a este comando justo después de `circuito:vivo --end`: dispara una ronda del scheduler
 * (mismo mecanismo y mismos candados: flock, kill switch, reclamo atómico) y deja en el log de
 * despacho el evento `slot_relanzado` con los segundos que el slot estuvo libre. Si el circuito
 * está en pausa no relanza nada (el evento queda como `slot_relanzado_omitido`).
 */
class RelanzarSlotCommand extends Command
{
    protected $signature = 'circuito:relanzar-slot
        {--sid= : slot que se acaba de soltar (wt-N)}
        {--libre-desde= : epoch en que el slot quedó libre}';

    protected $description = 'Relanza el slot recién soltado por tope de iteraciones sin esperar al cron (#3960).';

    public function handle(RoadmapCircuitoService $svc): int
    {
        $sid   = trim((string) $this->option('sid'));
        $desde = (int) $this->option('libre-desde') ?: time();

        if ($sid === '') {
            $this->error('Falta --sid.');

            return self::FAILURE;
        }

        if ($svc->isPaused()) {
            $this->escribir("slot_relanzado_omitido {$sid} motivo=pausa");

            return self::SUCCESS;
        }

        $this->call('circuito:scheduler');

        $libre = max(0, time() - $desde);
        $this->escribir("slot_relanzado {$sid} libre_seg={$libre}");
        $this->info("{$sid} relanzado tras {$libre}s libre.");

        return self::SUCCESS;
    }

    private function escribir(string $linea): void
    {
        $ruta = config('circuito.pool.log_despacho')
            ?: storage_path('logs/circuito-despacho-' . now()->format('Y-m-d') . '.log');
        @file_put_contents($ruta, '[' . now()->format('Y-m-d H:i:s') . '] ' . $linea . PHP_EOL, FILE_APPEND);
    }
}
