<?php

namespace App\Modules\Addons\Roadmap\Console;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapAdjuntoService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;

/**
 * #1819 (Fase 3 de #1797) — Evidencia visual de un item «listo-para-ver».
 *
 * Levanta la rama del worktree actual en un servidor PHP efímero de loopback (cola serial por
 * flock, solo dev), captura PNGs con node_modules/playwright y los guarda como ADJUNTOS del item
 * (RoadmapAdjuntoService: finfo, dedupe sha256, disco fuera de public/). Anota en el log del item
 * la URL del 8081 y la rama. Sin datos de clientes: por defecto solo captura rutas públicas;
 * para pantallas con login usar --estado con la sesión de un usuario TEMPORAL de pruebas.
 */
class EvidenciaVisualCommand extends Command
{
    protected $signature = 'roadmap:evidencia-visual {id : ID del item}
        {--ruta=* : rutas a capturar (default /login)}
        {--estado= : storageState de playwright de un usuario temporal de pruebas}
        {--puerto=0 : puerto del servidor efímero (0 = elige uno libre)}';

    protected $description = '#1819 — captura la rama en un servidor efímero y adjunta los PNG al item (solo dev).';

    public function handle(RoadmapAdjuntoService $adjuntos): int
    {
        if (app()->environment('production')) {
            $this->error('Solo dev.');

            return self::FAILURE;
        }
        $item = RoadmapItem::find($this->argument('id'));
        if (! $item) {
            $this->error('Item no encontrado.');

            return self::FAILURE;
        }
        $rutas = $this->option('ruta') ?: ['/login'];

        // Cola serial: una captura a la vez en toda la máquina.
        $lock = fopen('/tmp/megaisp-evidencia-visual.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            $this->error('No se pudo tomar la cola de capturas.');

            return self::FAILURE;
        }

        $puerto = (int) $this->option('puerto') ?: $this->puertoLibre();
        $router = base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:{$puerto}", '-t', base_path('public'), $router], base_path('public'));
        $server->start();
        $carpeta = sys_get_temp_dir() . '/evidencia-' . $item->id . '-' . getmypid();
        @mkdir($carpeta, 0700, true);

        try {
            usleep(800000);
            $env = $this->option('estado') ? ['STORAGE_STATE' => (string) $this->option('estado')] : [];
            $node = new Process(array_merge(['node', base_path('deploy/circuito/captura-evidencia.js'), "http://127.0.0.1:{$puerto}", $carpeta], $rutas), base_path(), $env);
            $node->setTimeout(300)->run();
            $this->line(trim($node->getOutput()));
            if (! $node->isSuccessful()) {
                $this->error('La captura falló: ' . trim($node->getErrorOutput()));

                return self::FAILURE;
            }

            $n = 0;
            foreach (glob($carpeta . '/captura-*.png') ?: [] as $png) {
                $nombre = "item-{$item->id}-" . basename($png);
                $file = new UploadedFile($png, $nombre, 'image/png', null, true);
                $r = $adjuntos->subir($file, 'Evidencia visual (captura automática de la rama)', null, [$item->id]);
                $this->info("Adjunto #{$r['adjunto']->id}" . ($r['duplicado'] ? ' (ya existía)' : '') . " ← {$nombre}");
                $n++;
            }
            $rama = trim((string) shell_exec('git -C ' . escapeshellarg(base_path()) . ' branch --show-current'));
            $this->info("URL de revisión: http://192.168.105.11:8081 (rama {$rama}); {$n} captura(s) adjuntas a #{$item->id}.");

            return $n > 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            $server->stop(2);
            array_map('unlink', glob($carpeta . '/*') ?: []);
            @rmdir($carpeta);
            flock($lock, LOCK_UN);
        }
    }

    private function puertoLibre(): int
    {
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $puerto = (int) explode(':', stream_socket_get_name($s, false))[1];
        fclose($s);

        return $puerto;
    }
}
