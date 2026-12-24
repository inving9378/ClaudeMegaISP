<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Services\ImportadorPostesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** #3174 — carga (y reversa) del levantamiento de postes. Sin --aplicar solo muestra qué haría. */
class ImportarPostesCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:importar-postes
        {archivo? : KMZ, KML, Excel o CSV del levantamiento}
        {--proyecto= : id del proyecto del mapa donde quedan los postes (obligatorio con --aplicar)}
        {--revertir= : lote a borrar (lo imprime la importación)}
        {--aplicar : escribe; sin esto solo muestra qué haría}
        {--confirmar-produccion= : en entorno protegido: "APLICAR EN PRODUCCION" (#2461)}';

    protected $description = 'Importa postes desde un KMZ/Excel del levantamiento, con reversa por lote';

    public function tablasQueEscribe(): array
    {
        return ['mapared_layers'];
    }

    public function handle(ImportadorPostesService $postes): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $lote = (string) $this->option('revertir');
        if ($lote !== '') {
            return $this->revertirLote($postes, $lote, $aplicar);
        }

        $archivo = (string) $this->argument('archivo');
        if ($archivo === '') {
            $this->error('Falta el archivo del levantamiento (o --revertir=<lote>).');

            return self::FAILURE;
        }
        try {
            $leido = $postes->leer($archivo);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $separados = $postes->separarDuplicados($leido['postes']);

        $this->info(sprintf('Postes leídos: %d · nuevos: %d · ya en el mapa o repetidos: %d',
            count($leido['postes']), count($separados['nuevos']), $separados['duplicados']));
        foreach ($leido['omitidos'] as $o) {
            $this->line("  omitido {$o['nombre']}: {$o['motivo']}");
        }
        if (! $aplicar) {
            $this->warn('Simulación: nada cambió. Repite con --aplicar --proyecto=<id>.');

            return self::SUCCESS;
        }

        $proyecto = (int) $this->option('proyecto');
        if (! $proyecto || ! DB::table('mapared_proyects')->where('id', $proyecto)->exists()) {
            $this->error('Con --aplicar hace falta --proyecto=<id> de un proyecto del mapa que exista.');

            return self::FAILURE;
        }
        if (! $separados['nuevos']) {
            $this->info('No hay postes nuevos que importar.');

            return self::SUCCESS;
        }
        if (! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $r = $postes->importar($separados['nuevos'], $proyecto);
        $reversa = "php artisan mapared:importar-postes --revertir={$r['lote']} --aplicar";
        $this->info("Creados: {$r['creados']}. Lote: {$r['lote']}");
        $this->line("Reversa: {$reversa}");
        $this->bitacoraCandado(['lote' => $r['lote'], 'filas_tocadas' => $r['creados'], 'reversa' => $reversa]);

        return self::SUCCESS;
    }

    private function revertirLote(ImportadorPostesService $postes, string $lote, bool $aplicar): int
    {
        if ($aplicar && ! $this->abrirCandado()) {
            return self::FAILURE;
        }
        $r = $postes->revertir($lote, $aplicar);
        $this->info(sprintf('Lote %s: %s %d poste(s); se conservan %d por estar en uso o editados.',
            $lote, $aplicar ? 'borrados' : 'se borrarían', count($r['borrables']), count($r['conservados'])));
        if ($r['conservados']) {
            $this->line('  conservados (id): '.implode(', ', $r['conservados']));
        }
        if (! $aplicar) {
            $this->warn('Simulación: nada cambió. Repite con --aplicar.');
        } else {
            $this->bitacoraCandado(['lote' => $lote, 'filas_tocadas' => count($r['borrables'])]);
        }

        return self::SUCCESS;
    }
}
