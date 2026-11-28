<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\CuotaPlanService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * #1887 — renueva la medición de cuota del plan sin depender de que corra una vuelta ni de que el
 * scheduler del circuito esté despachando. Solo lee archivos locales (registros .jsonl de las
 * vueltas); no llama a la IA ni toca la BD ni el umbral del ritmo (eso sigue en RitmoCircuitoService).
 */
class CuotaRenovarCommand extends Command
{
    protected $signature = 'circuito:cuota-renovar {--minutos=10 : Renueva solo si la medición tiene más de N minutos}';

    protected $description = 'Renueva la medición de cuota del plan desde los registros de vuelta si está vieja (sin IA).';

    public function handle(CuotaPlanService $cuota): int
    {
        $ruta = (string) config('circuito.cuota_plan.archivo');
        $j = is_file($ruta) ? json_decode((string) @file_get_contents($ruta), true) : null;
        $medido = is_array($j) ? (int) ($j['medido_at'] ?? 0) : 0;

        if ($medido > 0 && Carbon::createFromTimestamp($medido)->diffInMinutes(now()) < (int) $this->option('minutos')) {
            $this->line('Medición vigente; nada que renovar.');

            return self::SUCCESS;
        }

        $this->line($cuota->actualizarDesdeVueltas() ? 'Medición renovada.' : 'Sin medición más nueva en los registros.');

        return self::SUCCESS;
    }
}
