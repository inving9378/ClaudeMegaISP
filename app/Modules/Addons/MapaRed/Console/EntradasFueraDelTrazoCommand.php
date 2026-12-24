<?php

namespace App\Modules\Addons\MapaRed\Console;

use App\Modules\Addons\MapaRed\Console\Concerns\ConCandadoProduccion;
use App\Modules\Addons\MapaRed\Support\EntradasFueraDelTrazo;
use Illuminate\Console\Command;

/**
 * #2499 — entradas de cable capturadas dos veces: la capa ligada cae a más de 30 m del trazo (misma tolerancia que
 * OtrosExtremosCaja) y el cable ya tiene su entrada válida. Simulación por defecto; --aplicar corrige con respaldo JSON;
 * --revertir=<archivo> restaura. Solo en dev: se niega en producción o en otra base.
 */
class EntradasFueraDelTrazoCommand extends Command
{
    use ConCandadoProduccion;

    protected $signature = 'mapared:entradas-fuera-del-trazo
        {--aplicar : borra las entradas (y sus uniones/asignaciones); sin esto solo lista}
        {--revertir= : restaura desde el JSON de respaldo}
        {--dir= : carpeta del respaldo (defecto /home/meganet/respaldos/dev-2499-<fecha>)}
        {--confirmar-produccion= : no aplica: este comando se niega fuera de dev}';

    protected $description = '#2499: lista y corrige entradas de cable fuera del trazo (captura doble). Solo dev, con respaldo y reversa.';

    public function tablasQueEscribe(): array
    {
        return EntradasFueraDelTrazo::TABLAS;
    }

    public function handle(EntradasFueraDelTrazo $svc): int
    {
        $escribe = $this->option('aplicar') || $this->option('revertir');
        if ($escribe && ($this->esProduccion() || config('database.connections.'.config('database.default').'.database') !== 'megaisp')) {
            $this->error('Se niega a escribir: solo corre en dev (APP_ENV=local, base megaisp).');

            return self::FAILURE;
        }
        if ($archivo = $this->option('revertir')) {
            if (! is_file($archivo)) {
                $this->error("No existe el respaldo: {$archivo}");

                return self::FAILURE;
            }
            $snap = json_decode(file_get_contents($archivo), true)['tablas'] ?? null;
            if (! is_array($snap)) {
                $this->error('El archivo no es un respaldo de este comando.');

                return self::FAILURE;
            }
            $this->info('Restaurado: '.json_encode($svc->revertir($snap)));

            return self::SUCCESS;
        }

        $filas = $svc->buscar();
        $this->table(['entrada', 'cable', 'capa', 'tipo', 'input', 'm al trazo', 'válidas en el cable', 'dependientes'],
            array_map(fn ($f) => [$f['id'], $f['cable'], $f['capa'], $f['dialog'], $f['input'], $f['metros'], $f['validas_en_cable'],
                json_encode(array_filter($f['dep']))], $filas));
        $ok = array_values(array_filter($filas, fn ($f) => $svc->esCapturaDoble($f)));
        $this->line(count($filas).' fuera del trazo; '.count($ok).' con entrada válida en el mismo cable (se corrigen); las demás NO se tocan.');
        if (! $this->option('aplicar')) {
            $this->warn('Simulación: nada cambió. Repite con --aplicar.');

            return self::SUCCESS;
        }
        if (! $ok) {
            return self::SUCCESS;
        }
        $ids = array_column($ok, 'id');
        $dir = rtrim($this->option('dir') ?: '/home/meganet/respaldos/dev-2499-'.date('Ymd-Hi'), '/');
        @mkdir($dir, 0750, true);
        $json = "{$dir}/entradas-fuera-del-trazo.json";
        file_put_contents($json, json_encode(['creado' => now()->toIso8601String(), 'ids' => $ids, 'tablas' => $svc->snapshot($ids)], JSON_UNESCAPED_UNICODE));
        $this->line("Respaldo JSON: {$json}");
        $antes = $svc->conteos();
        $this->info('Borrado: '.json_encode($svc->aplicar($ids)));
        $this->line('Conteos antes: '.json_encode($antes));
        $this->line('Conteos después: '.json_encode($svc->conteos()));
        $this->line("Reversa: php artisan mapared:entradas-fuera-del-trazo --revertir={$json}");

        return self::SUCCESS;
    }

    private function esProduccion(): bool
    {
        return app(\App\Modules\Addons\MapaRed\Support\CandadoAplicarProduccion::class)->protegido();
    }
}
