<?php

namespace App\Console\Commands\Active;

use App\Services\Rama\ReporteImpactoService;
use Illuminate\Console\Command;

/**
 * Item #2799 — qué trae una rama (p. ej. henry/<rama>) contra main, para que Irving revise antes de mezclar por partes.
 *
 *   php artisan rama:reporte-impacto henry/ventas
 *   php artisan rama:reporte-impacto henry/ventas --html --salida=/tmp/impacto.html
 *
 * Solo lee git: no escribe en el repo ni en la base.
 */
class RamaReporteImpactoCommand extends Command
{
    protected $signature = 'rama:reporte-impacto
        {rama : rama o commit a revisar}
        {--base=main : contra qué se compara}
        {--html : sale en HTML en vez de Markdown}
        {--salida= : archivo donde guardarlo (si no, a pantalla)}';

    protected $description = 'Reporte de impacto de una rama contra main (archivos, migraciones, permisos, rutas, choques y riesgo para producción)';

    public function handle(): int
    {
        $svc = new ReporteImpactoService(base_path());
        $rama = (string) $this->argument('rama');
        $base = (string) $this->option('base');
        foreach ([$rama, $base] as $ref) {
            if (!$svc->existeRama($ref)) {
                $this->error("No existe la rama o commit '$ref'.");
                return self::FAILURE;
            }
        }
        $r = $svc->generar($rama, $base);
        $texto = $this->option('html') ? $svc->html($r) : $svc->markdown($r);
        if ($destino = $this->option('salida')) {
            file_put_contents($destino, $texto);
            $this->info("Reporte guardado en $destino");
        } else {
            $this->line($texto);
        }
        return self::SUCCESS;
    }
}
