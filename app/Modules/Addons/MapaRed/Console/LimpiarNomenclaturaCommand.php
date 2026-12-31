<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\LimpiarNomenclaturaService;
use App\Modules\Addons\MapaRed\Services\RespaldoNomenclaturaService;
use Illuminate\Console\Command;

/** #3128 — limpieza de descuadres de nomenclatura (mapa > catálogo > a mano). Simulación por defecto. */
class LimpiarNomenclaturaCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:limpiar-nomenclatura
        {--aplicar : escribe (con respaldo previo); sin esto solo simula}
        {--revertir= : lote a deshacer}
        {--distrito-por-carpeta : si la caja no trae distrito, tomarlo de su carpeta «DISTRITO n»}
        {--csv= : nombre del CSV de revisión a mano bajo storage/app/limpiar-nomenclatura/ (solo ids)}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}
        {--respaldo-dir= : carpeta del respaldo previo (defecto config mapared.nomenclatura_respaldo_dir)}';

    protected $description = '#3128: limpia descuadres cliente/nomenclatura/caja (simulación por defecto, por lote y reversible).';

    public function tablasQueEscribe(): array
    {
        return LimpiarNomenclaturaService::TABLAS;
    }

    public function handle(LimpiarNomenclaturaService $svc, RespaldoNomenclaturaService $respaldo): int
    {
        if ($lote = $this->option('revertir')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            $r = $svc->revertir($lote);
            $this->info("Revertidos: {$r['revertidos']} · omitidos por cambios posteriores: {$r['omitidos']}");
            $this->bitacoraCandado(['lote' => $lote, 'filas_tocadas' => $r['revertidos'], 'reversa' => 'no aplica (es la reversa)']);

            return self::SUCCESS;
        }

        $aplicar = (bool) $this->option('aplicar');
        if ($aplicar) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            $resp = $respaldo->respaldarTablas($this->tablasQueEscribe(), $this->option('respaldo-dir') ?: null);
            if (! $resp['ok']) {
                $this->error($resp['error'].' No se escribió nada.');

                return self::FAILURE;
            }
            $this->info('Respaldo previo: '.$resp['archivo']);
        }

        $r = $svc->ejecutar($aplicar, (bool) $this->option('distrito-por-carpeta'));
        $this->line('Modo: '.($aplicar ? 'APLICAR' : 'SIMULACIÓN (no escribe)'));
        foreach ($r['cambios'] as $k => $n) {
            $this->line('  '.str_pad($k, 36).$n);
        }
        $this->line('Para revisar a mano (sin tocar):');
        foreach (array_count_values(array_column($r['manual'], 0)) as $k => $n) {
            $this->line('  '.str_pad($k, 36).$n);
        }

        if ($csv = $this->option('csv')) {
            $dir = storage_path('app/limpiar-nomenclatura');
            @mkdir($dir, 0775, true);
            $ruta = $dir.'/'.basename($csv);
            $fh = fopen($ruta, 'w');
            fputcsv($fh, ['motivo', 'tipo', 'id']);
            foreach ($r['manual'] as $fila) {
                fputcsv($fh, $fila);
            }
            fclose($fh);
            $this->line("CSV: {$ruta}");
        }

        if ($aplicar) {
            $reversa = "php artisan mapared:limpiar-nomenclatura --revertir={$r['lote']}";
            $this->info("Lote: {$r['lote']} · deshacer: {$reversa}");
            $this->bitacoraCandado(['lote' => $r['lote'], 'filas_tocadas' => array_sum($r['cambios']), 'reversa' => $reversa]);
        }

        return self::SUCCESS;
    }
}
