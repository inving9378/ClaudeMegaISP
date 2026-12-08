<?php

namespace App\Modules\Addons\Talento\Support;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEquipo;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\EquiposService;
use Illuminate\Support\Collection;

/**
 * Item #1200, Fase E3 — asignar una orden a un equipo fijo. Único lugar con las reglas:
 *
 * - Solo con órdenes en equipo activas (#1325: ordenes_equipo + participantes_d8). Apagado = inerte.
 * - Permiso talento.work_orders.assign_team. super-administrator y DESARROLLADOR asignan a
 *   cualquier área; cualquier otro, solo a los equipos del área que supervisa.
 * - El equipo debe estar activo y ser del área del tipo de orden.
 * - Los integrantes los pone el servidor (los de hoy en el equipo), no el navegador; el líder es
 *   uno de ellos. La orden guarda esa copia: si después el equipo cambia, la orden no.
 */
final class AsignacionEquipo
{
    public const PERMISO = 'talento.work_orders.assign_team';

    /** Una orden lleva como máximo un responsable más los auxiliares de #1325. */
    public const MAX_INTEGRANTES = OrdenEquipo::MAX_AUXILIARES + 1;

    /** ¿El usuario puede asignar órdenes a los equipos de esta área? */
    public static function puedeAsignar(User $usuario, TalentoArea $area): bool
    {
        if (! $usuario->can(self::PERMISO)) {
            return false;
        }
        if ($usuario->isAdmin()) {
            return true;
        }
        $ficha = TalentoColaborador::where('user_id', $usuario->id)->value('id');

        return $ficha && (int) $area->supervisor_colaborador_id === (int) $ficha;
    }

    /** Equipos activos que el usuario puede usar para este tipo, con sus integrantes de hoy. */
    public static function equiposPara(User $usuario, TalentoWorkOrderType $tipo): Collection
    {
        $area = $tipo->talento_area_id ? TalentoArea::find($tipo->talento_area_id) : null;
        if (! OrdenEquipo::activo($tipo) || ! $area || ! $area->active || ! self::puedeAsignar($usuario, $area)) {
            return collect();
        }

        return TalentoEquipo::activos()->where('talento_area_id', $area->id)
            ->with(['miembrosActuales.colaborador.user'])->orderBy('nombre')->get()
            ->map(fn (TalentoEquipo $e) => [
                'id' => $e->id, 'nombre' => $e->nombre,
                'integrantes' => $e->miembrosActuales
                    ->filter(fn ($m) => $m->colaborador && $m->colaborador->user_id)
                    ->map(fn ($m) => [
                        'colaborador_id' => $m->talento_colaborador_id,
                        'user_id' => $m->colaborador->user_id,
                        'nombre' => EquiposService::nombreDe($m->colaborador),
                    ])->sortBy('nombre')->values(),
            ])->values();
    }

    /**
     * Valida la asignación a un equipo y devuelve el líder, los auxiliares y el equipo.
     *
     * @return array{lider: TalentoColaborador, auxiliares: Collection<TalentoColaborador>, equipo: TalentoEquipo}
     *       | array{error: string, status: int}
     */
    public static function resolver(User $usuario, TalentoWorkOrderType $tipo, int $equipoId, int $liderColaboradorId): array
    {
        if (! OrdenEquipo::activo($tipo)) {
            return ['error' => 'Las órdenes en equipo todavía no están activas.', 'status' => 422];
        }
        if (! $usuario->can(self::PERMISO)) {
            return ['error' => 'No tienes permiso para asignar órdenes a un equipo.', 'status' => 403];
        }
        $area = $tipo->talento_area_id ? TalentoArea::find($tipo->talento_area_id) : null;
        if (! $area) {
            return ['error' => "El tipo «{$tipo->name}» no tiene área: no se le puede asignar un equipo.", 'status' => 422];
        }
        $equipo = TalentoEquipo::with(['miembrosActuales.colaborador.user'])->find($equipoId);
        if (! $equipo || ! $equipo->active) {
            return ['error' => 'Ese equipo no existe o está desactivado.', 'status' => 422];
        }
        if ((int) $equipo->talento_area_id !== (int) $area->id) {
            return ['error' => "El equipo «{$equipo->nombre}» no es del área «{$area->nombre}».", 'status' => 422];
        }
        if (! self::puedeAsignar($usuario, $area)) {
            return ['error' => "Solo el supervisor del área «{$area->nombre}» puede asignarle órdenes a sus equipos.", 'status' => 403];
        }

        $activos = TalentoColaborador::activos()
            ->whereIn('id', $equipo->miembrosActuales->pluck('talento_colaborador_id'))
            ->whereNotNull('user_id')->with('user')->get()->keyBy('id');
        if ($activos->count() !== $equipo->miembrosActuales->count()) {
            return ['error' => "Alguien del equipo «{$equipo->nombre}» ya no está activo; quítalo del equipo antes de asignarle órdenes.", 'status' => 422];
        }
        if ($activos->isEmpty()) {
            return ['error' => "El equipo «{$equipo->nombre}» no tiene integrantes.", 'status' => 422];
        }
        if ($activos->count() > self::MAX_INTEGRANTES) {
            return ['error' => "El equipo «{$equipo->nombre}» tiene {$activos->count()} integrantes; una orden lleva como máximo " . self::MAX_INTEGRANTES . '.', 'status' => 422];
        }
        $lider = $activos->get($liderColaboradorId);
        if (! $lider) {
            return ['error' => 'El líder tiene que ser integrante del equipo.', 'status' => 422];
        }

        return ['lider' => $lider, 'auxiliares' => $activos->except($lider->id)->values(), 'equipo' => $equipo];
    }
}
