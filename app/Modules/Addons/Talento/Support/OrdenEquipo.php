<?php

namespace App\Modules\Addons\Talento\Support;

use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\OrderParticipantsService;
use Illuminate\Support\Collection;

/**
 * Órdenes en equipo (#1325): un responsable y hasta MAX_AUXILIARES auxiliares.
 *
 * - Todos quedan en task_user (así la orden les sale en su app y en «Mi día») y el responsable se
 *   guarda como principal en talento_order_participants (OrderParticipantsService).
 * - Detrás de unificacion.interruptores.ordenes_equipo, que además necesita participantes_d8. Con el
 *   interruptor apagado una orden tiene una sola persona, como antes. Las de planta externa tienen su propio
 *   interruptor (ordenes_equipo_planta_externa, 8-dic-2026): valen 0 puntos, así que no cambian el pago.
 * - Puntos: los cuenta LiquidationService por cada persona en task_user. Mientras el reparto por rol
 *   (porcentajes_rol_d8b) esté apagado, cada integrante recibe la orden completa.
 */
class OrdenEquipo
{
    public const MAX_AUXILIARES = 5;

    /**
     * ¿Se pueden poner auxiliares? Con las órdenes en equipo generales encendidas, en cualquier orden. Si no, y con
     * $de (la orden o su tipo), también en las de planta externa (8-dic-2026, ordenes_equipo_planta_externa).
     */
    public static function activo(Task|TalentoWorkOrderType|null $de = null): bool
    {
        if ((bool) config('unificacion.interruptores.ordenes_equipo') && app(OrderParticipantsService::class)->activo()) {
            return true;
        }

        return $de !== null && self::dePlantaExterna($de);
    }

    /**
     * 8-dic-2026 (decisión de David): el encargado de planta externa manda a una persona, a dos o a una cuadrilla con
     * su líder. Solo en planta externa: esas órdenes valen 0 puntos y no se cobran, así que el pago no cambia. Los
     * interruptores generales (y el reparto 70/30 del pago) siguen como estén.
     */
    public static function plantaExternaActiva(): bool
    {
        return (bool) config('unificacion.interruptores.ordenes_equipo_planta_externa')
            && app(OrderParticipantsService::class)->hayTabla();
    }

    /** Lo que ve quien asigna una orden de planta externa: si puede poner a varias personas. */
    public static function activoEnPlantaExterna(): bool
    {
        return self::activo() || self::plantaExternaActiva();
    }

    public static function dePlantaExterna(Task|TalentoWorkOrderType $de): bool
    {
        if (! self::plantaExternaActiva()) {
            return false;
        }
        if ($de instanceof TalentoWorkOrderType) {
            return $de->area === TalentoWorkOrderType::AREA_PLANTA_EXTERNA;
        }

        return PlantaExterna::esOrden($de);
    }

    /** De estas órdenes (ids de tasks), las que pueden llevar auxiliares. */
    public static function idsConEquipo(array $taskIds): array
    {
        if (! $taskIds || self::activo()) {
            return $taskIds;
        }
        if (! self::plantaExternaActiva()) {
            return [];
        }
        $tipos = PlantaExterna::tipos();

        return $tipos ? Task::whereIn('id', $taskIds)->whereIn('talento_type_id', $tipos)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    /** Reparto que se aplicará al pago, para mostrarlo al asignar (porcentajes de D8b). */
    public static function reparto(): array
    {
        $activo = (bool) config('unificacion.interruptores.porcentajes_rol_d8b');

        return [
            'activo'      => $activo,
            'responsable' => $activo ? (float) config('unificacion.interruptores.porcentajes_rol_d8b_responsable', 100) : 100.0,
            'auxiliar'    => $activo ? (float) config('unificacion.interruptores.porcentajes_rol_d8b_participante', 100) : 100.0,
        ];
    }

    /** user_id del responsable: el principal guardado o, si no hay, el primero asignado. */
    public static function responsableUserId(Task $task): ?int
    {
        if (self::activo($task)) {
            foreach (app(OrderParticipantsService::class)->listar('task', $task->id) as $p) {
                if ($p['rol'] === 'principal') {
                    return (int) $p['user_id'];
                }
            }
        }

        return $task->users->first()?->id;
    }

    /** user_ids de los auxiliares, en el orden en que se guardaron. Vacío con el interruptor apagado. */
    public static function auxiliaresUserIds(Task $task): array
    {
        if (! self::activo($task)) {
            return [];
        }
        $responsable = self::responsableUserId($task);

        return collect(app(OrderParticipantsService::class)->listar('task', $task->id))
            ->map(fn ($p) => (int) $p['user_id'])
            ->filter(fn ($id) => $id !== $responsable)
            ->values()
            ->all();
    }

    /** Responsable y auxiliares en task_user y en participantes. Sin el interruptor, solo el responsable. */
    /**
     * #1200 Fase E3 — $copia: ['equipo_id' => ?, 'asignado_por' => ?], la copia de quiénes eran al
     * asignar (ver OrderParticipantsService::fijar). Sin $copia se conserva la que había.
     */
    public static function asignar(Task $task, int $responsableUserId, array $auxiliaresUserIds = [], array $copia = []): void
    {
        $auxiliares = self::activo($task)
            ? array_values(array_diff(array_unique(array_map('intval', $auxiliaresUserIds)), [$responsableUserId]))
            : [];

        $task->users()->sync([$responsableUserId, ...$auxiliares]);
        app(OrderParticipantsService::class)->fijar('task', $task->id, $responsableUserId,
            array_map(fn ($id) => ['user_id' => $id], $auxiliares), $copia);
    }

    /**
     * Valida los auxiliares pedidos (ids de talento_colaboradores): activos, con usuario, distintos del
     * responsable y sin pasar del máximo.
     *
     * @return Collection<TalentoColaborador>|string  los colaboradores o el mensaje de error
     */
    public static function resolverAuxiliares(array $colaboradorIds, int $responsableColaboradorId, ?TalentoWorkOrderType $tipo = null): Collection|string
    {
        $ids = array_values(array_unique(array_map('intval', $colaboradorIds)));
        if (! $ids) {
            return collect();
        }
        if (! self::activo($tipo)) {
            return 'Las órdenes en equipo todavía no están activas.';
        }
        if (in_array($responsableColaboradorId, $ids, true)) {
            return 'El responsable no puede ser también auxiliar.';
        }
        if (count($ids) > self::MAX_AUXILIARES) {
            return 'Una orden lleva como máximo ' . self::MAX_AUXILIARES . ' auxiliares.';
        }

        $colaboradores = TalentoColaborador::activos()->with('user')->whereIn('id', $ids)->whereNotNull('user_id')->get();
        if ($colaboradores->count() !== count($ids)) {
            return 'Alguno de los auxiliares ya no está activo o no tiene usuario; quítalo y elige a otra persona.';
        }

        return $colaboradores->sortBy(fn ($c) => array_search($c->id, $ids, true))->values();
    }
}
