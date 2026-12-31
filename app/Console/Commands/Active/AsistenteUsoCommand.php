<?php

namespace App\Console\Commands\Active;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reporte de uso de JARVIS (el asistente flotante) por persona. Solo lectura y sin el texto de
 * los mensajes: cuenta mensajes, herramientas usadas y cambios confirmados/cancelados.
 */
class AsistenteUsoCommand extends Command
{
    protected $signature = 'asistente:uso {--dias=30 : Ventana en días hacia atrás}';

    protected $description = 'Uso de JARVIS por persona: mensajes, herramientas, cambios confirmados y cancelados';

    public function handle(): int
    {
        $dias = max(1, (int) $this->option('dias'));
        $desde = now()->subDays($dias);

        $filas = [];
        $fila = function (int $uid) use (&$filas) {
            return $filas[$uid] ??= ['mensajes' => 0, 'herramientas' => 0, 'confirmados' => 0, 'cancelados' => 0];
        };

        $mensajes = DB::table('asistente_mensajes as m')
            ->join('asistente_conversaciones as c', 'c.id', '=', 'm.conversacion_id')
            ->where('m.created_at', '>=', $desde)
            ->groupBy('c.user_id', 'm.rol')
            ->select('c.user_id', 'm.rol', DB::raw('COUNT(*) as total'))
            ->get();
        foreach ($mensajes as $r) {
            $f = $fila((int) $r->user_id);
            if ($r->rol === 'user') {
                $f['mensajes'] += (int) $r->total;
            } elseif ($r->rol === 'herramienta') {
                $f['herramientas'] += (int) $r->total;
            }
            $filas[(int) $r->user_id] = $f;
        }

        $acciones = DB::table('asistente_acciones')
            ->where('created_at', '>=', $desde)
            ->whereIn('estado', ['ejecutada', 'cancelada'])
            ->groupBy('user_id', 'estado')
            ->select('user_id', 'estado', DB::raw('COUNT(*) as total'))
            ->get();
        foreach ($acciones as $r) {
            $f = $fila((int) $r->user_id);
            $f[$r->estado === 'ejecutada' ? 'confirmados' : 'cancelados'] += (int) $r->total;
            $filas[(int) $r->user_id] = $f;
        }

        if (!$filas) {
            $this->info("Sin uso de JARVIS en los últimos {$dias} días.");

            return self::SUCCESS;
        }

        $nombres = DB::table('users')->whereIn('id', array_keys($filas))->pluck('login_user', 'id');
        uasort($filas, fn ($a, $b) => $b['mensajes'] <=> $a['mensajes']);

        $rows = [];
        foreach ($filas as $uid => $f) {
            $rows[] = [$uid, $nombres[$uid] ?? '(borrado)', $f['mensajes'], $f['herramientas'], $f['confirmados'], $f['cancelados']];
        }
        $this->info("Uso de JARVIS por persona — últimos {$dias} días");
        $this->table(['id', 'usuario', 'mensajes', 'herramientas', 'confirmados', 'cancelados'], $rows);

        return self::SUCCESS;
    }
}
