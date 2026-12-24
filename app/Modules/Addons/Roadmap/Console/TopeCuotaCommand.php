<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Services\RitmoCircuitoService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * #3077 — tope del freno de cuota del circuito. Regla fija: 80 %.
 *
 *   php artisan circuito:tope-cuota                         → muestra el tope vigente
 *   php artisan circuito:tope-cuota 88 --motivo="…"         → tope temporal (81 a 88) hasta el reinicio de la semana
 *   php artisan circuito:tope-cuota --quitar                → regresa a 80 ya
 *
 * El tope temporal es una autorización explícita de Irving: vence sola al reiniciarse la semana de
 * cuota o cuando el freno se reactiva con ella, y queda en el log `roadmap_externo`.
 */
class TopeCuotaCommand extends Command
{
    protected $signature = 'circuito:tope-cuota
        {valor? : tope temporal en %, de 81 a 88}
        {--motivo= : quién lo autorizó y por qué (obligatorio para subirlo)}
        {--quitar : regresa el tope a 80 ya}';

    protected $description = '#3077: muestra, sube temporalmente (hasta el reinicio de la semana) o quita el tope del freno de cuota del circuito.';

    public function handle(RitmoCircuitoService $ritmo): int
    {
        if ($this->option('quitar')) {
            $q = $ritmo->quitarTopeTemporal('quitado', 'Quitado a mano con circuito:tope-cuota --quitar.');
            $this->line($q ? 'Tope temporal quitado.' : 'No había tope temporal.');

            return $this->mostrar($ritmo);
        }
        if ($this->argument('valor') !== null) {
            $motivo = trim((string) $this->option('motivo'));
            if ($motivo === '') {
                $this->error('Falta --motivo: subir el tope es una autorización explícita (quién y por qué).');

                return self::FAILURE;
            }
            try {
                $t = $ritmo->autorizarTopeTemporal((int) $this->argument('valor'), 'consola:' . get_current_user(), $motivo);
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->info("Tope temporal {$t['valor']} % hasta {$t['hasta']} (reinicio de la semana de cuota).");
        }

        return $this->mostrar($ritmo);
    }

    private function mostrar(RitmoCircuitoService $ritmo): int
    {
        $t = $ritmo->topeTemporal();
        $this->line('Tope vigente: ' . $ritmo->umbralSemana() . ' % · tope fijo: ' . $ritmo->umbralBase() . ' %'
            . ($t ? " · temporal {$t['valor']} % hasta {$t['hasta']} ({$t['motivo']})" : ' · sin tope temporal'));

        return self::SUCCESS;
    }
}
