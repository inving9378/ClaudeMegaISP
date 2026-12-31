<?php

namespace App\Console\Commands\Active;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Lista lo que JARVIS no pudo hacer (activity_log log_name='jarvis', descripción «Pendiente: ...»),
 * agrupado por texto. Solo lectura: es la lista de qué capacidad agregarle después.
 */
class AsistentePendientesCommand extends Command
{
    protected $signature = 'asistente:pendientes {--dias=30 : Ventana en días hacia atrás}';

    protected $description = 'Pendientes que JARVIS anotó (lo que no pudo hacer), agrupados por texto';

    public function handle(): int
    {
        $dias = max(1, (int) $this->option('dias'));

        $filas = DB::table('activity_log')
            ->where('log_name', 'jarvis')
            ->where('description', 'like', 'Pendiente:%')
            ->where('created_at', '>=', now()->subDays($dias))
            ->groupBy('description')
            ->select('description', DB::raw('COUNT(*) as veces'), DB::raw('MAX(created_at) as ultima'))
            ->orderByDesc('veces')
            ->orderByDesc('ultima')
            ->get();

        if ($filas->isEmpty()) {
            $this->info("Sin pendientes anotados por JARVIS en los últimos {$dias} días.");

            return self::SUCCESS;
        }

        $this->info("Pendientes de JARVIS — últimos {$dias} días");
        $this->table(
            ['veces', 'última', 'pendiente'],
            $filas->map(fn ($f) => [$f->veces, $f->ultima, trim(substr($f->description, strlen('Pendiente:')))])->all()
        );

        return self::SUCCESS;
    }
}
