<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Support\AsignacionEquipo;
use App\Modules\Addons\Talento\Support\AreaColaborador;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use App\Modules\Addons\Talento\Services\EquiposService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Item #1200 Fase E3 — para el bloque «Asignación» de «Nueva orden de trabajo»: los equipos que el
 * usuario puede usar con un tipo de orden (los de su área si es supervisor; todos si es admin) y las
 * personas del área para el modo «Personas». Las reglas viven en Support\AsignacionEquipo.
 */
class TalentoOrdenEquiposController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:' . AsignacionEquipo::PERMISO);
    }

    public function index(Request $request): JsonResponse
    {
        $tipo = TalentoWorkOrderType::findOrFail((int) $request->query('type_id'));
        $area = $tipo->talento_area_id ? TalentoArea::find($tipo->talento_area_id) : null;
        $puede = $area && $area->active && AsignacionEquipo::puedeAsignar($request->user(), $area);

        return response()->json([
            'area'     => $area ? ['id' => $area->id, 'nombre' => $area->nombre] : null,
            'equipos'  => AsignacionEquipo::equiposPara($request->user(), $tipo),
            'personas' => $puede
                ? AreaColaborador::colaboradoresDe($area)
                    ->reject(fn ($c) => (int) $c->id === (int) $area->supervisor_colaborador_id)
                    ->map(fn ($c) => ['colaborador_id' => $c->id, 'user_id' => $c->user_id, 'nombre' => EquiposService::nombreDe($c)])
                    ->sortBy('nombre')->values()
                : [],
            // 17-dic-2026 (jefe de planta externa): gente de otras áreas (p. ej. un vendedor que también sale a campo)
            // que puede ir de auxiliar en «Personas». El líder sigue siendo del área.
            'otras_personas' => $puede ? self::otrasPersonas($request->user(), $area) : [],
            'max_integrantes' => AsignacionEquipo::MAX_INTEGRANTES,
        ]);
    }

    /** Colaboradores activos con usuario que no son del área, de los que el usuario puede asignar. */
    public static function otrasPersonas(\App\Models\User $usuario, TalentoArea $area): array
    {
        $delArea = AreaColaborador::colaboradoresDe($area)->pluck('id')->all();
        $query = TalentoColaborador::activos()->whereNotNull('user_id')->with('user')
            ->whereNotIn('id', array_merge($delArea, array_filter([(int) $area->supervisor_colaborador_id])));
        $visibles = app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($usuario);
        if ($visibles !== null) {
            $query->whereIn('id', $visibles);
        }

        return $query->get()
            ->map(fn ($c) => ['colaborador_id' => $c->id, 'user_id' => $c->user_id, 'nombre' => EquiposService::nombreDe($c)])
            ->sortBy('nombre')->values()->all();
    }
}
