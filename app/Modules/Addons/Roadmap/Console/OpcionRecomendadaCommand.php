<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Console\Command;

/** #1803 (fase 1 de #1795) — enciende/apaga/consulta el interruptor «opción recomendada dev-only». */
class OpcionRecomendadaCommand extends Command
{
    protected $signature = 'circuito:opcion-recomendada {accion : encender | apagar | estado} {--quien= : Quién lo mueve}';

    protected $description = 'Interruptor «opción recomendada dev-only» (ON por default; apagado = comportamiento anterior).';

    public function handle(RoadmapCircuitoService $svc): int
    {
        $accion = (string) $this->argument('accion');
        if ($accion === 'estado') {
            $this->line('Opción recomendada dev-only: ' . ($svc->opcionRecomendadaActiva() ? 'ENCENDIDA' : 'APAGADA'));

            return self::SUCCESS;
        }
        if (! in_array($accion, ['encender', 'apagar'], true)) {
            $this->error('Acción desconocida. Usa: encender | apagar | estado.');

            return self::FAILURE;
        }
        $quien = trim((string) $this->option('quien')) ?: ('consola:' . (get_current_user() ?: 'desconocido'));
        $svc->setOpcionRecomendada($accion === 'encender', $quien);
        $this->info('Opción recomendada dev-only: ' . ($accion === 'encender' ? 'ENCENDIDA' : 'APAGADA'));

        return self::SUCCESS;
    }
}
