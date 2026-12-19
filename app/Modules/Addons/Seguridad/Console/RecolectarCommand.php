<?php

namespace App\Modules\Addons\Seguridad\Console;

use App\Modules\Addons\Seguridad\Services\Recolector;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Lo corre cada minuto el temporizador megaisp-seguridad-recolector (lo instala «Instalar
 * dependencias» del módulo, como el usuario web). No va en el schedule de Laravel: así funciona
 * igual en dev, que no corre schedule:run.
 */
class RecolectarCommand extends Command
{
    protected $signature = 'seguridad:recolectar {--json : Imprime el resumen completo}';

    protected $description = 'Panel de Seguridad: lee lo nuevo de los logs y del tráfico, aplica las reglas y deja los bloqueos al servicio de protección';

    public function handle(Recolector $recolector): int
    {
        try {
            $activo = ModuleManagerService::instance()->isActive('addon-seguridad');
        } catch (\Throwable) {
            $activo = false;
        }
        if (! $activo || ! Schema::hasTable('seguridad_actividad')) {
            $this->line('El módulo Seguridad no está instalado o está desactivado; no hay nada que hacer.');

            return self::SUCCESS;
        }

        $r = $recolector->correr();
        if (isset($r['omitido'])) {
            $this->line($r['omitido']);

            return self::SUCCESS;
        }
        if ($this->option('json')) {
            $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        foreach ($r['fuentes'] as $f) {
            $this->line(sprintf('%-16s %6d líneas %6d eventos%s', $f['nombre'], $f['lineas'], $f['eventos'], $f['error'] ? "  ({$f['error']}: {$f['ruta']})" : ''));
        }
        $this->line(sprintf('Tráfico: %s · bloqueos nuevos: %d automáticos, %d reincidentes · %s · %d ms',
            $r['trafico']['estado'] ?? '-', count($r['automaticos']), count($r['reincidentes']),
            $r['publicado'] ? 'lista entregada al servicio de protección' : 'sin servicio de protección (no se aplicó nada)', $r['duracion_ms']));

        return self::SUCCESS;
    }
}
