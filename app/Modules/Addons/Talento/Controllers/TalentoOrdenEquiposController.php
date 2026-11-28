<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Support\AsignacionEquipo;
use App\Modules\Addons\Talento\Support\AreaColaborador;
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
            'max_integrantes' => AsignacionEquipo::MAX_INTEGRANTES,
        ]);
    }
}
