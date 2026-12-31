<?php

namespace App\Console\Commands\Active;

use App\Models\Task;
use App\Models\TaskNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Avisa (notificación interna, sin WhatsApp) a los asignados de tareas ToDo/InProgress que
 * vencen en las próximas N horas, una sola vez por tarea (#3775).
 */
class AvisarTareasPorVencerCommand extends Command
{
    public const TITULO = 'Tarea por vencer';

    protected $signature = 'scheduling:avisar-por-vencer {--horas= : Ventana en horas (default config)}';
    protected $description = 'Avisa a los asignados de tareas que vencen en las próximas 24 h (una vez por tarea)';

    public function handle(): int
    {
        $horas = (int) ($this->option('horas') ?: config('scheduling.aviso_por_vencer_horas', 24));
        $ahora = now();

        $tareas = Task::query()
            ->whereIn('status', ['ToDo', 'InProgress'])
            ->where(fn ($q) => $q->whereNull('archived')->orWhere('archived', 0))
            ->whereNotNull('end_time')
            ->whereBetween('end_time', [$ahora->format('Y-m-d H:i:s'), $ahora->copy()->addHours($horas)->format('Y-m-d H:i:s')])
            ->whereNotExists(fn ($q) => $q->selectRaw(1)->from('task_notifications')
                ->whereColumn('task_notifications.task_id', 'tasks.id')
                ->where('task_notifications.title', self::TITULO))
            ->with('users')
            ->get();

        $avisadas = 0;
        foreach ($tareas as $tarea) {
            if ($tarea->users->isEmpty()) {
                continue;
            }
            // sendNotifications() toma al autor de auth(); en consola no hay sesión.
            Auth::setUser($tarea->users->first());
            $tarea->sendNotifications(in_array($tarea->priority, ['Alta', 'Media', 'Baja'], true) ? $tarea->priority : null, $tarea->users, self::TITULO);
            $avisadas++;
        }

        $this->info("Tareas avisadas: {$avisadas}");
        return self::SUCCESS;
    }
}
