<?php

namespace App\Console\Commands\Active;

use App\Services\Fotos\FotosPrivadasService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * #1732 (F1) — copia las fotos que hoy están en el disco público (Mapa de red y cierres de la app vieja)
 * al disco privado `fotos_privadas`, con el mismo path relativo. Idempotente; NO borra los originales
 * (ellos son el respaldo) y deja un manifiesto con sha256 de lo copiado.
 *
 *   php artisan fotos:copiar-a-privado --dry-run   (default: solo cuenta y lista)
 *   php artisan fotos:copiar-a-privado --apply
 */
class FotosCopiarAPrivadoCommand extends Command
{
    protected $signature = 'fotos:copiar-a-privado {--dry-run : Solo muestra qué copiaría (default)} {--apply : Copia de verdad}';

    protected $description = 'Copia las fotos públicas (Mapa de red y cierres de la app vieja) al disco privado, sin borrar los originales';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && $this->option('dry-run')) {
            $this->error('Usa --dry-run o --apply, no los dos.');

            return self::INVALID;
        }

        $publico = Storage::disk('public');
        $privado = Storage::disk(FotosPrivadasService::DISCO);

        $candidatos = collect($publico->allFiles('mapa-red'))
            ->merge(collect($publico->directories('uploads/task'))->flatMap(fn ($d) => $publico->allFiles($d . '/closure')))
            ->values();

        $copiadas = $omitidas = $fallidas = 0;
        $manifiesto = [];

        foreach ($candidatos as $path) {
            if ($privado->exists($path) && $privado->size($path) === $publico->size($path)) {
                $omitidas++;
                continue;
            }
            if (! $apply) {
                $this->line("copiaría: {$path}");
                $copiadas++;
                continue;
            }
            $flujo = $publico->readStream($path);
            if ($flujo && $privado->writeStream($path, $flujo)) {
                $manifiesto[] = ['path' => $path, 'bytes' => $publico->size($path), 'sha256' => hash_file('sha256', $publico->path($path))];
                $copiadas++;
            } else {
                $this->warn("falló: {$path}");
                $fallidas++;
            }
            if (is_resource($flujo)) {
                fclose($flujo);
            }
        }

        if ($apply && $manifiesto) {
            $archivo = 'fotos-respaldo/manifiesto-' . now()->format('Ymd-His') . '.json';
            Storage::disk('local')->put($archivo, json_encode($manifiesto, JSON_PRETTY_PRINT));
            $this->info('Manifiesto: storage/app/' . $archivo);
        }

        $this->info(($apply ? 'Copiadas' : 'Por copiar') . ": {$copiadas} · ya estaban: {$omitidas} · fallidas: {$fallidas} · originales intactos.");

        return $fallidas ? self::FAILURE : self::SUCCESS;
    }
}
