<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Services\TaskScheduleService;
use Carbon\Carbon;

/**
 * Regla ÚNICA de choque de agenda de las órdenes de trabajo de Talento (item #1227, nace en #1225).
 *
 * La usan los tres flujos que ponen una orden en la agenda de alguien:
 *  - Crear:       TalentoWorkOrderController::store
 *  - Editar:      OrdenPendienteService::editar
 *  - Reprogramar: AgendaOrdenesService::reprogramar (panel de Órdenes, «Mi día» del portal y app)
 *
 * Regla:
 *  - Una orden con hora ocupa la franja [inicio, inicio + 1 h) de la persona asignada.
 *  - Choca con otra orden ABIERTA de la misma persona que se encime con esa franja. Abierta =
 *    AgendaOrdenesService::ESTADOS_ABIERTOS (Pendiente o En curso), la misma definición del #1225:
 *    Completada/Validada (status Done) no cuentan y las eliminadas tampoco (SoftDeletes de tasks).
 *  - Sin hora (00:00) nunca choca: ocupa el día, no una franja. Ni la nueva ni las existentes.
 *  - Al editar o reprogramar se excluye la propia orden ($excluirTaskId).
 *  - 18-nov-2026 (plática Irving–David): la hora se elige en punto o a la media, sin minutos sueltos
 *    («le ponen 10:02 y ya entra»). franjas() dice qué medias horas del día tiene libres cada quien.
 */
class ChoqueAgendaOrdenes
{
    public const PASO_MINUTOS = 30;

    public const MENSAJE_HORA = 'Elige la hora en punto o a la media (por ejemplo 10:00 o 10:30).';

    /** Primera y última media hora que se ofrecen al agendar. */
    public const PRIMERA_FRANJA = '07:00';
    public const ULTIMA_FRANJA  = '20:00';

    /** true si la hora es en punto o a la media (o no trae hora: ocupa el día). */
    public function horaPermitida(?Carbon $inicio): bool
    {
        return ! $inicio || ($inicio->minute % self::PASO_MINUTOS === 0 && $inicio->second === 0);
    }

    /**
     * null si no choca. Si choca, la falla con el mismo formato de los servicios de órdenes:
     * ['ok' => false, 'codigo' => 422, 'mensaje' => …, 'choque' => id de la otra orden].
     */
    public function verificar(?User $usuario, ?Carbon $inicio, ?int $excluirTaskId = null): ?array
    {
        if (! $usuario || ! $inicio) {
            return null;
        }
        $otra = $this->buscar($usuario->id, $inicio, $excluirTaskId);
        if (! $otra) {
            return null;
        }

        return [
            'ok'      => false,
            'codigo'  => 422,
            'mensaje' => $this->mensaje($otra, $usuario),
            'choque'  => $otra->id,
        ];
    }

    /** Otra orden abierta del usuario que se encima con [inicio, inicio + 1 h), o null. */
    public function buscar(int $userId, Carbon $inicio, ?int $excluirTaskId = null): ?Task
    {
        if ($inicio->format('H:i') === '00:00') {
            return null;
        }

        return $this->conHora($userId, $inicio->toDateString(), $excluirTaskId)
            ->first(fn (array $o) => $this->seEncima($inicio, $o['inicio']))['task'] ?? null;
    }

    /**
     * Las medias horas del día y si cada una está libre para empezar una orden de 1 h:
     * [['hora' => '10:00', 'ocupada' => true, 'por' => '#1720 Instalación a las 10:00'], …].
     */
    public function franjas(int $userId, string $fecha, ?int $excluirTaskId = null): array
    {
        $ordenes = $this->conHora($userId, $fecha, $excluirTaskId);
        $ultima  = Carbon::parse($fecha . ' ' . self::ULTIMA_FRANJA);
        $franjas = [];
        for ($h = Carbon::parse($fecha . ' ' . self::PRIMERA_FRANJA); $h->lte($ultima); $h->addMinutes(self::PASO_MINUTOS)) {
            $choca = $ordenes->first(fn (array $o) => $this->seEncima($h, $o['inicio']));
            $franjas[] = [
                'hora'    => $h->format('H:i'),
                'ocupada' => (bool) $choca,
                'por'     => $choca
                    ? '#' . $choca['task']->id . ($choca['task']->talentoType ? ' ' . $choca['task']->talentoType->name : '')
                        . ' a las ' . $choca['inicio']->format('H:i')
                    : null,
            ];
        }

        return $franjas;
    }

    /** Órdenes abiertas del usuario ese día que tienen hora, con su inicio. */
    private function conHora(int $userId, string $fecha, ?int $excluirTaskId): \Illuminate\Support\Collection
    {
        return Task::with('talentoType')
            ->whereNotNull('talento_type_id')
            ->whereIn('status', AgendaOrdenesService::ESTADOS_ABIERTOS)
            ->whereDate('start_date', $fecha)
            ->when($excluirTaskId, fn ($q) => $q->whereKeyNot($excluirTaskId))
            ->whereHas('users', fn ($u) => $u->where('users.id', $userId))
            ->orderBy('start_time')
            ->get()
            ->map(fn (Task $t) => ['task' => $t, 'inicio' => TaskScheduleService::start($t->start_date, $t->start_time)])
            ->filter(fn (array $o) => $o['inicio'] && $o['inicio']->format('H:i') !== '00:00')
            ->values();
    }

    /** Dos órdenes de 1 h se enciman si una empieza antes de que termine la otra. */
    private function seEncima(Carbon $a, Carbon $b): bool
    {
        return $a->lt($b->copy()->addHour()) && $b->lt($a->copy()->addHour());
    }

    /** Mismo texto en los tres flujos: con qué orden choca, de quién y a qué hora. */
    public function mensaje(Task $otra, ?User $usuario): string
    {
        $quien      = $usuario ? (trim($usuario->name . ' ' . $usuario->father_last_name) ?: "Usuario #{$usuario->id}") : 'Esta persona';
        $otraInicio = TaskScheduleService::start($otra->start_date, $otra->start_time);

        return "Choque de agenda: {$quien} ya tiene la orden #{$otra->id}"
            . ($otra->talentoType ? " ({$otra->talentoType->name})" : '')
            . ' el ' . $otraInicio->format('d/m') . ' a las ' . $otraInicio->format('H:i')
            . '. Elige otra hora u otra persona.';
    }
}
