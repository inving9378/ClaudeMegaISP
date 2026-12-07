<?php

namespace App\Modules\Addons\Talento\Support;

use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\MapaCampoService;
use Illuminate\Support\Str;

/**
 * 2-dic-2026 (jefe de planta externa): las órdenes de planta externa son del área, no solo de quien se le asignó.
 * Cualquiera del área las ve y las puede hacer; quien la inicia sin ser suya la toma y quien entra a una en curso
 * se suma (OrdenTrabajoUnifiedService::sumarAlEquipo). También ven las carpetas del jefe, sin poder cambiarlas.
 *
 * Quién es del área: la misma regla que la pestaña Mapa (MapaCampoService::veMapa): el área asignada en su ficha o,
 * sin área, la de su departamento (AreaColaborador), y el supervisor del área. Sin el área dada de alta, cuenta el
 * departamento «Planta externa».
 */
final class PlantaExterna
{
    public static function area(): ?TalentoArea
    {
        return app(MapaCampoService::class)->area();
    }

    /** @return int[] ids de los tipos de orden de planta externa */
    public static function tipos(): array
    {
        return TalentoWorkOrderType::where('area', TalentoWorkOrderType::AREA_PLANTA_EXTERNA)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function esOrden(?Task $task): bool
    {
        return $task !== null && $task->talento_type_id !== null && in_array((int) $task->talento_type_id, self::tipos(), true);
    }

    public static function esDelArea(?TalentoColaborador $colaborador): bool
    {
        if (! $colaborador || $colaborador->status !== 'active') {
            return false;
        }
        $area = self::area();
        if (! $area) {
            return Str::lower(Str::ascii(trim((string) $colaborador->department))) === Str::lower(Str::ascii(MapaCampoService::AREA));
        }

        return AreaColaborador::pertenece($colaborador, $area) || (int) $area->supervisor_colaborador_id === (int) $colaborador->id;
    }

    /** @return int[] ids de los colaboradores del área, con su supervisor */
    public static function colaboradorIds(): array
    {
        $area = self::area();
        if (! $area) {
            return TalentoColaborador::activos()->get(['id', 'department'])
                ->filter(fn ($c) => Str::lower(Str::ascii(trim((string) $c->department))) === Str::lower(Str::ascii(MapaCampoService::AREA)))
                ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }
        $ids = AreaColaborador::colaboradoresDe($area)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($area->supervisor_colaborador_id) {
            $ids[] = (int) $area->supervisor_colaborador_id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * 7-dic-2026: el jefe: el supervisor del área o quien revisa las carpetas (talento.recorridos.manage). Cuando sube
     * fotos o cierra una orden de su gente lo hace a nombre de ella (OrdenTrabajoUnifiedService::porSuGente).
     */
    public static function esJefe(?TalentoColaborador $colaborador): bool
    {
        if (! $colaborador || $colaborador->status !== 'active') {
            return false;
        }
        $area = self::area();
        if ($area && (int) $area->supervisor_colaborador_id === (int) $colaborador->id) {
            return true;
        }

        return (bool) $colaborador->user?->can(MapaCampoService::PERMISO_REVISAR);
    }

    /** ¿Puede trabajar esta orden aunque no se le haya asignado? */
    public static function puedeTrabajar(Task $task, ?TalentoColaborador $colaborador): bool
    {
        return self::esOrden($task) && self::esDelArea($colaborador);
    }
}
