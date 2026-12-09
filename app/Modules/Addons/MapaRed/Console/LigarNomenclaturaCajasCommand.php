<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\LigarNomenclaturaCajasService;
use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use Illuminate\Console\Command;

/** #2072 — liga el catálogo de nomenclatura con sus cajas. Simulación por defecto; escribe solo con --aplicar. */
class LigarNomenclaturaCajasCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:ligar-nomenclatura-cajas
        {--aplicar : escribe solo nomenclatures.mapared_layer_id (respaldo + transacción)}
        {--revertir= : tabla de respaldo a deshacer}
        {--distrito-por-carpeta : si la caja no trae distrito, tomarlo de su carpeta «DISTRITO n»}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}
        {--csv= : nombre de archivo CSV bajo storage/app/ligar-nomenclatura/ (solo ids)}';

    protected $description = '#2072: liga las nomenclaturas sin caja con su caja en Red (simulación por defecto).';

    public function tablasQueEscribe(): array
    {
        return ['nomenclatures'];
    }

    public function handle(LigarNomenclaturaCajasService $svc): int
    {
        if ($t = $this->option('revertir')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            $n = $svc->revertir($t);
            $this->info('Filas desligadas: '.$n);
            $this->bitacoraCandado(['lote' => $t, 'filas_tocadas' => $n, 'reversa' => 'no aplica (es la reversa)']);

            return self::SUCCESS;
        }
        $r = $svc->analizar((bool) $this->option('distrito-por-carpeta'));
        $this->line('Modo: '.($this->option('aplicar') ? 'APLICAR' : 'SIMULACIÓN (no escribe)')
            .($this->option('distrito-por-carpeta') ? ' · distrito por carpeta' : ''));
        $this->line('Cajas a ligar: '.count($r['ligas']));
        $this->line('Filas del catálogo por resultado:');
        foreach ($r['filas'] as $k => $n) {
            $this->line('  '.str_pad($k, 28).$n);
        }
        $this->line('Cajas no ligadas, por motivo (primeros 20 ids):');
        foreach ($r['cajas'] as $k => $ids) {
            $this->line('  '.str_pad($k, 28).count($ids).' → '.implode(',', array_slice($ids, 0, 20)));
        }

        if ($csv = $this->option('csv')) {
            $dir = storage_path('app/ligar-nomenclatura');
            @mkdir($dir, 0775, true);
            $ruta = $dir.'/'.basename($csv);
            $fh = fopen($ruta, 'w');
            fputcsv($fh, ['resultado', 'caja_id', 'filas']);
            foreach ($r['ligas'] as $caja => $ids) {
                fputcsv($fh, ['ligables', $caja, count($ids)]);
            }
            foreach ($r['cajas'] as $k => $ids) {
                foreach ($ids as $id) {
                    fputcsv($fh, [$k, $id, '']);
                }
            }
            fclose($fh);
            $this->line("CSV: {$ruta}");
        }

        if ($this->option('aplicar')) {
            if (! $this->abrirCandado()) {
                return self::FAILURE;
            }
            [$tabla, $n] = $svc->aplicar($r['ligas']);
            $this->info("Filas ligadas: {$n} · respaldo: ".($tabla ?? '(nada que ligar)'));
            $this->bitacoraCandado(['lote' => $tabla, 'filas_tocadas' => $n, 'reversa' => $tabla ? "php artisan mapared:ligar-nomenclatura-cajas --revertir={$tabla} --confirmar-produccion=\"APLICAR EN PRODUCCION\"" : null]);
        } else {
            $this->comment('Simulación: sin escrituras. Usa --aplicar para escribir.');
        }

        return self::SUCCESS;
    }
}
