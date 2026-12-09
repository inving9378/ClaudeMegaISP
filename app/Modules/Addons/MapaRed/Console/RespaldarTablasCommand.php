<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Services\RespaldoNomenclaturaService;
use App\Modules\Addons\MapaRed\Support\CandadoAplicarProduccion;
use Illuminate\Console\Command;

/**
 * #2461 — toma el respaldo que pide el candado de producción: volcado gzip de las tablas que escribe un comando
 * y un manifiesto (base, tablas, bytes, sha256, hora) que el candado verifica antes de dejar escribir.
 * Solo lee la base; escribe dos archivos en la carpeta de respaldos (fuera del repo).
 */
class RespaldarTablasCommand extends Command
{
    protected $signature = 'mapared:respaldar-tablas
        {--para= : comando cuyas tablas se respaldan (p. ej. mapared:ligar-clientes-lotes)}
        {--tablas= : o la lista de tablas, separadas por coma}
        {--dir= : carpeta (defecto config mapared.aplicar_produccion.respaldo_dir)}';

    protected $description = '#2461: respaldo verificado de las tablas que escribe un comando del mapa (lo exige --aplicar en producción).';

    public function handle(RespaldoNomenclaturaService $respaldo, CandadoAplicarProduccion $candado): int
    {
        $tablas = $this->tablas();
        if (! $tablas) {
            $this->error('Indica --para=<comando del mapa que escribe> o --tablas=a,b.');

            return self::FAILURE;
        }
        $dir = rtrim((string) ($this->option('dir') ?: $candado->dirRespaldos()), '/');
        if (! is_dir($dir) || ! is_writable($dir)) {
            $this->error("La carpeta de respaldos no existe o no se puede escribir: {$dir}");
            $this->line("Créala una vez: sudo mkdir -p {$dir} && sudo chown www-data:www-data {$dir} && sudo chmod 750 {$dir}");

            return self::FAILURE;
        }
        $sello = date('Ymd-His');
        $r = $respaldo->respaldarTablas($tablas, $dir, $sello);
        if (! $r['ok']) {
            $this->error($r['error']);

            return self::FAILURE;
        }
        $manifiesto = ['creado' => now()->toIso8601String(), 'base' => $candado->base(), 'tablas' => $tablas, 'archivo' => $r['archivo'],
            'bytes' => filesize($r['archivo']), 'sha256' => hash_file('sha256', $r['archivo']), 'para' => $this->option('para')];
        $json = "{$dir}/respaldo-{$sello}.json";
        file_put_contents($json, json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @chmod($json, 0640);
        $this->info("Respaldo: {$r['archivo']} (".number_format($manifiesto['bytes']).' bytes)');
        $this->line("Manifiesto: {$json}");
        $this->line('Tablas: '.implode(', ', $tablas));
        $this->line("Vale {$candado->minutos()} minutos para el candado. Restaurar: gunzip -c {$r['archivo']} | mysql <base>");

        return self::SUCCESS;
    }

    /** @return string[] */
    private function tablas(): array
    {
        if ($para = (string) $this->option('para')) {
            $cmd = $this->getApplication()?->all()[$para] ?? null;
            if (! $cmd || ! method_exists($cmd, 'tablasQueEscribe')) {
                $this->error("{$para} no es un comando del mapa con candado de producción.");

                return [];
            }

            return array_values(array_unique($cmd->tablasQueEscribe()));
        }

        return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->option('tablas'))),
            fn ($t) => preg_match('/^[a-z0-9_]+$/', $t))));
    }
}
