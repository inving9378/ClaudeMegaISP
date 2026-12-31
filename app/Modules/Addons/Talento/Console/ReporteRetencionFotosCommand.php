<?php

namespace App\Modules\Addons\Talento\Console;

use App\Modules\Addons\Talento\Models\TalentoWorkOrderMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Reporte de fotos de evidencia vencidas (#4172). Solo lectura: no borra ni mueve nada. */
class ReporteRetencionFotosCommand extends Command
{
    protected $signature   = 'talento:retencion-fotos {--meses= : Plazo en meses (por defecto config talento.retencion_fotos.meses)}';
    protected $description = 'Reporta cuántas fotos de evidencia superan el plazo de retención (24 meses). Nunca borra.';

    public function handle(): int
    {
        $meses = $this->option('meses') !== null ? (int) $this->option('meses') : (int) config('talento.retencion_fotos.meses', 24);

        $total    = TalentoWorkOrderMedia::query()->count();
        $vencidas = TalentoWorkOrderMedia::query()->vencidas($meses);
        $n        = (clone $vencidas)->count();
        $bytes    = (int) (clone $vencidas)->sum(DB::raw('COALESCE(bytes, 0)'));
        $masVieja = (clone $vencidas)->min(DB::raw('COALESCE(captured_at, created_at)'));

        $this->line("Plazo: {$meses} meses · fotos totales: {$total}");
        $this->info("Vencidas: {$n} (" . round($bytes / 1048576, 1) . ' MB)' . ($masVieja ? " · la más vieja: {$masVieja}" : ''));
        $this->comment('Modo reporte: no se borró ni se movió nada.');

        return self::SUCCESS;
    }
}
