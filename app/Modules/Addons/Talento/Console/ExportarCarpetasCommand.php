<?php

namespace App\Modules\Addons\Talento\Console;

use App\Modules\Addons\Talento\Services\TrasladoCarpetasService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * 4-dic-2026: arma el .zip con las carpetas de planta externa de una persona para pasarlas a otro servidor con
 * talento:carpetas-importar. Solo lee; el .zip queda en storage/app/traslados (privado, nunca en el repositorio:
 * lleva fotos y nombres de usuario). Ver TrasladoCarpetasService.
 */
class ExportarCarpetasCommand extends Command
{
    protected $signature = 'talento:carpetas-exportar
        {login : login_user de quien hizo las carpetas (el jefe de planta externa)}
        {--carpeta=* : id de una carpeta; se repite. Sin él, todas las suyas sin borrar}
        {--salida= : ruta del .zip (por defecto storage/app/traslados/carpetas-<login>-<fecha>.zip)}';

    protected $description = 'Exporta carpetas de planta externa (pines, rutas, órdenes, evidencias) a un .zip para importarlas en otro servidor.';

    public function handle(TrasladoCarpetasService $traslado): int
    {
        try {
            $r = $traslado->exportar((string) $this->argument('login'), array_map('intval', (array) $this->option('carpeta')), $this->option('salida') ?: null);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Carpetas: ' . collect($r['carpetas'])->map(fn ($c) => "#{$c['id']} «{$c['titulo']}»")->implode(', '));
        $this->table(['Qué', 'Cuántos'], collect($r['resumen'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->info("Archivo: {$r['archivo']}");
        $this->line('Lleva fotos y nombres de usuario: no se sube al repositorio ni a una página pública.');

        return self::SUCCESS;
    }
}
