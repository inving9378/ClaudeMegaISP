<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Controllers\TalentoMobileApiController;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Incidencias de órdenes en `tasks` (#1326): lo que el técnico reporta con «No puedo completar» (desde la app 1.39,
 * «Cancelar orden»: pide cancelarla y el supervisor la aprueba —se elimina— o la rechaza —se la regresa—).
 *
 * Una incidencia sin atender manda la orden al supervisor: el técnico ya no la ve en sus listas (solo su detalle, como «Incidencia») y no la
 * puede iniciar, y quien gestiona órdenes la ve en la bandeja de Talento › Órdenes. Editarla,
 * reprogramarla, eliminarla o regresarla al técnico la deja atendida.
 */
class IncidenciasOrdenService
{
    /** Mismas claves que acepta la app; «El cliente canceló» desde #1326. */
    public const MOTIVOS = [
        'cliente_cancelo' => 'El cliente canceló',
        'cliente_ausente' => 'Cliente ausente',
        'sin_acceso'      => 'Sin acceso al lugar',
        'falta_material'  => 'Falta material',
        'olt_sin_senal'   => 'OLT sin señal',
        'riesgo'          => 'Riesgo en el lugar',
        'otro'            => 'Otro',
    ];

    public const ATENCIONES = ['editada', 'reprogramada', 'eliminada', 'regresada'];

    private static ?bool $conColumnas = null;

    /** Sin la migración de #1326 todavía no hay bandeja: nada cuenta como abierta. */
    public static function disponible(): bool
    {
        return self::$conColumnas ??= Schema::hasColumn('talento_work_order_incidents', 'atendida_at');
    }

    /** La incidencia sin atender más reciente de una orden, o null. */
    public function abierta(int $taskId): ?array
    {
        if (! self::disponible()) {
            return null;
        }
        $i = DB::table('talento_work_order_incidents as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.created_by')
            ->where('i.tarea_id', $taskId)
            ->whereNull('i.atendida_at')
            ->orderByDesc('i.id')
            ->first(['i.id', 'i.motivo', 'i.nota', 'i.created_at', 'u.name', 'u.father_last_name']);

        return $i ? [
            'id'           => (int) $i->id,
            'motivo'       => $i->motivo,
            'motivo_texto' => self::MOTIVOS[$i->motivo] ?? $i->motivo,
            'nota'         => $i->nota,
            'cuando'       => $i->created_at,
            'por'          => trim(($i->name ?? '') . ' ' . ($i->father_last_name ?? '')) ?: null,
        ] : null;
    }

    /** Filtra una consulta de `tasks` a las que tienen una incidencia sin atender. */
    public function scopeConAbierta(Builder $query): Builder
    {
        if (! self::disponible()) {
            return $query->whereRaw('1=0');
        }

        return $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('talento_work_order_incidents as i')
            ->whereColumn('i.tarea_id', 'tasks.id')
            ->whereNull('i.atendida_at'));
    }

    /**
     * Lo contrario: las que no tienen incidencia sin atender. 21-nov-2026 (David): la orden que el técnico canceló
     * con «No puedo completar» sale de sus listas (Hoy, atrasadas, calendario, semana, mapa) mientras el supervisor
     * la atiende; si se la regresa, vuelve a salirle. El detalle de la orden sí lo sigue abriendo.
     */
    public function scopeSinAbierta(Builder $query): Builder
    {
        if (! self::disponible()) {
            return $query;
        }

        return $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))
            ->from('talento_work_order_incidents as i')
            ->whereColumn('i.tarea_id', 'tasks.id')
            ->whereNull('i.atendida_at'));
    }

    /**
     * Aviso al teléfono de quien tiene que atenderla (21-nov-2026): quien asignó la orden y el jefe directo del
     * técnico, si gestionan órdenes. En la web la ven en la bandeja de Talento › Órdenes.
     */
    public function avisarSupervisor(Task $task, User $tecnico, string $motivo, ?string $nota): void
    {
        $jefe = TalentoColaborador::where('user_id', $tecnico->id)->value('supervisor_id');
        $ids = array_filter([(int) $task->assigned_by, (int) TalentoColaborador::whereKey($jefe)->value('user_id')]);
        $quien = trim($tecnico->name . ' ' . $tecnico->father_last_name);
        $texto = mb_strimwidth(trim((self::MOTIVOS[$motivo] ?? $motivo) . ($nota ? ": {$nota}" : '')), 0, 160, '…');

        foreach (User::whereIn('id', array_unique($ids))->where('id', '!=', $tecnico->id)->get() as $supervisor) {
            if (! $supervisor->can('talento.work_orders.manage')) {
                continue;
            }
            try {
                TalentoMobileApiController::sendPushToUser(
                    $supervisor->id,
                    'Orden cancelada por el técnico',
                    "{$quien} no pudo hacer la orden #{$task->id}. {$texto}",
                    ['type' => 'incidencia_reportada', 'tarea_id' => (string) $task->id]
                );
            } catch (\Throwable $e) {
                Log::warning('Talento incidencias: no salió el aviso al supervisor', ['task_id' => $task->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /** El supervisor no aprobó la cancelación: la orden le vuelve a salir al técnico y se le avisa. */
    public function avisarRechazo(Task $task): void
    {
        foreach ($task->users()->get(['users.id']) as $tecnico) {
            try {
                TalentoMobileApiController::sendPushToUser(
                    $tecnico->id,
                    'No se aprobó la cancelación',
                    "Tu supervisor no aprobó cancelar la orden #{$task->id}; sigue en tu lista.",
                    ['type' => 'ot_assigned', 'ot_id' => $task->id]
                );
            } catch (\Throwable $e) {
                Log::warning('Talento incidencias: no salió el aviso al técnico', ['task_id' => $task->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /** Deja atendidas las incidencias abiertas de una orden. Devuelve cuántas. */
    public function atender(int $taskId, string $atencion, ?int $userId): int
    {
        if (! self::disponible()) {
            return 0;
        }

        return DB::table('talento_work_order_incidents')
            ->where('tarea_id', $taskId)
            ->whereNull('atendida_at')
            ->update(['atendida_at' => now(), 'atendida_por' => $userId, 'atencion' => $atencion, 'updated_at' => now()]);
    }
}
