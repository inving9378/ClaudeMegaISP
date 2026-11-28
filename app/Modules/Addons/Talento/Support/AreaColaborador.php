<?php

namespace App\Modules\Addons\Talento\Support;

use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Services\DepartamentoCatalogo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Item #1200, Fase E1 — a qué área pertenece un colaborador.
 *
 * Regla única: el área asignada (`talento_area_id`) o, si no tiene, el área activa cuyo nombre
 * coincide con su departamento (con las equivalencias del catálogo de departamentos). Así no hay
 * que rellenar los datos de las personas: el área queda fija cuando entra a un equipo (Fase E2).
 */
final class AreaColaborador
{
    /** Área del colaborador o null si no corresponde a ninguna. */
    public static function de(TalentoColaborador $colaborador): ?TalentoArea
    {
        if ($colaborador->talento_area_id) {
            return TalentoArea::find($colaborador->talento_area_id);
        }

        return self::porDepartamento($colaborador->department, TalentoArea::activas()->get());
    }

    /** ¿El colaborador pertenece a esta área? */
    public static function pertenece(TalentoColaborador $colaborador, TalentoArea $area): bool
    {
        return self::de($colaborador)?->id === $area->id;
    }

    /** Colaboradores activos del área: los asignados y, sin área asignada, los de su departamento. */
    public static function colaboradoresDe(TalentoArea $area): Collection
    {
        $areas = TalentoArea::activas()->get();

        return TalentoColaborador::activos()->with('user')->get()
            ->filter(fn (TalentoColaborador $c) => $c->talento_area_id
                ? (int) $c->talento_area_id === $area->id
                : self::porDepartamento($c->department, $areas)?->id === $area->id)
            ->values();
    }

    /** Área activa que supervisa este colaborador, o null. */
    public static function areaQueSupervisa(TalentoColaborador $colaborador): ?TalentoArea
    {
        return TalentoArea::activas()->where('supervisor_colaborador_id', $colaborador->id)->first();
    }

    private static function porDepartamento(?string $departamento, Collection $areas): ?TalentoArea
    {
        $departamento = trim((string) $departamento);
        if ($departamento === '') {
            return null;
        }
        $claves = array_filter([self::clave($departamento), self::clave(DepartamentoCatalogo::normalizar($departamento))]);

        return $areas->first(fn (TalentoArea $a) => in_array(self::clave($a->nombre), $claves, true));
    }

    private static function clave(?string $valor): string
    {
        return Str::lower(Str::ascii(trim((string) $valor)));
    }
}
