<?php

namespace App\Modules\Addons\Talento\Console;

use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoLiquidation;
use App\Modules\Addons\Talento\Services\LiquidationService;
use App\Modules\Addons\Talento\Services\ReglaDePagoService;
use App\Modules\Addons\Talento\Support\PayWeek;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Liquidación de la semana como BORRADOR para todos (17-nov-2026, decisión de Irving): al cerrar la
 * semana ya aparece cuánto pagarle a cada quien. No cierra ni paga nada: una persona la revisa en
 * Liquidaciones, la cierra y la paga. Corre después de evaluar las reglas de desempeño para que el bono
 * de la regla ya esté en la cuenta. Se salta a quien no tiene regla de pago y las ya cerradas.
 */
class LiquidarSemanaCommand extends Command
{
    protected $signature   = 'talento:liquidar-semana {--semana= : Un día dentro de la semana (Y-m-d); por omisión la última semana cerrada}';
    protected $description = 'Calcula como borrador la liquidación de la semana de cada colaborador activo con regla de pago. No cierra ni paga.';

    public function handle(LiquidationService $liquidaciones, ReglaDePagoService $reglas): int
    {
        $semana = $this->option('semana')
            ? PayWeek::boundsFor(Carbon::parse($this->option('semana'))->setTime(12, 0))
            : PayWeek::lastCompleted();
        $inicio = Carbon::parse($semana['period_start']);
        $fin = Carbon::parse($semana['period_end']);
        $this->info("Semana {$semana['period_start']} a {$semana['period_end']}");

        $cuenta = ['calculadas' => 0, 'sin_regla' => 0, 'cerradas' => 0, 'errores' => 0];

        foreach (TalentoColaborador::activos()->with('user')->get() as $colaborador) {
            if (! $reglas->vigente($colaborador->id, $fin)) {
                $cuenta['sin_regla']++;
                continue;
            }
            $cerrada = TalentoLiquidation::where('colaborador_id', $colaborador->id)
                ->where('period_start', $inicio->toDateString())
                ->where('period_end', $fin->toDateString())
                ->where('status', 'closed')
                ->exists();
            if ($cerrada) {
                $cuenta['cerradas']++;
                continue;
            }

            try {
                $liq = $liquidaciones->calculate($colaborador->id, $inicio, $fin);
                $cuenta['calculadas']++;
                $this->line(sprintf('  %s: $%s', $colaborador->user->name ?? "#{$colaborador->id}", number_format((float) $liq->gross_pay, 2)));
            } catch (\Throwable $e) {
                $cuenta['errores']++;
                $this->warn("  #{$colaborador->id}: {$e->getMessage()}");
            }
        }

        $this->info(sprintf('Borradores: %d | Sin regla de pago: %d | Ya cerradas: %d | Errores: %d',
            $cuenta['calculadas'], $cuenta['sin_regla'], $cuenta['cerradas'], $cuenta['errores']));

        return $cuenta['errores'] ? self::FAILURE : self::SUCCESS;
    }
}
