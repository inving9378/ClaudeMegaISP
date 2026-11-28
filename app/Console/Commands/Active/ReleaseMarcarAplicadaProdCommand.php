<?php

namespace App\Console\Commands\Active;

use App\Models\Release;
use Illuminate\Console\Command;

/**
 * Item #1436 — En dev no hay forma de enterarse de cuándo producción aplicó una versión
 * (modelo PULL). Este comando deja ese dato a mano (quien lo corre lo confirma en prod), para
 * que la excepción `contraccion_de: V{n}` del candado de migraciones pueda cumplirse.
 * Solo escribe `releases.aplicada_en_prod_at` en la BD en la que se corre.
 */
class ReleaseMarcarAplicadaProdCommand extends Command
{
    protected $signature = 'releases:marcar-aplicada-prod {version : p. ej. V1.74 o V1.74-05.11.2026} {--fecha= : fecha/hora real (Y-m-d [H:i]); por defecto ahora}';

    protected $description = 'Registra la fecha en que producción aplicó una versión (para el candado de migraciones, #1436)';

    public function handle(): int
    {
        $base = 'V'.ltrim((string) $this->argument('version'), 'Vv');
        $release = Release::where('version', $base)->orWhere('version', 'like', $base.'-%')->orderByDesc('id')->first();
        if (! $release) {
            $this->error("No existe release {$base}.");

            return 1;
        }

        try {
            $fecha = $this->option('fecha') ? \Illuminate\Support\Carbon::parse($this->option('fecha')) : now();
        } catch (\Throwable $e) {
            $this->error('Fecha inválida.');

            return 1;
        }

        $release->aplicada_en_prod_at = $fecha;
        $release->save();
        $this->info("{$release->version}: aplicada_en_prod_at = {$fecha}");

        return 0;
    }
}
