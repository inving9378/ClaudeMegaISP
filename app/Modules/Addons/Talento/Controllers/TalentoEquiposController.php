<?php

namespace App\Modules\Addons\Talento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoEquipo;
use App\Modules\Addons\Talento\Services\EquiposService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Item #1200 Fase E2 — pantalla «Equipos»: equipos fijos de un área (planta externa) y su
 * supervisor. Las reglas viven en EquiposService; aquí solo se recibe y se responde.
 *
 * Todo exige talento.teams.manage (aquí, en config/route_permission.php y en las rutas).
 */
class TalentoEquiposController extends Controller
{
    public const PERMISO = 'talento.teams.manage';

    public function __construct(private EquiposService $equipos)
    {
        $this->middleware('can:' . self::PERMISO);
    }

    /** Pantalla «Equipos» (Talento). */
    public function index()
    {
        return view('addon-talento::talento.equipos');
    }

    /** Estado de un área; sin area_id, la de planta externa (o la primera activa). */
    public function estado(Request $request): JsonResponse
    {
        $area = $request->filled('area_id')
            ? TalentoArea::activas()->findOrFail((int) $request->query('area_id'))
            : (TalentoArea::activas()->where('nombre', TalentoArea::PLANTA_EXTERNA)->first() ?? TalentoArea::activas()->orderBy('nombre')->firstOrFail());

        return response()->json($this->equipos->estado($area));
    }

    public function crear(Request $request): JsonResponse
    {
        $data = $request->validate(['area_id' => 'required|integer', 'nombre' => 'required|string|max:200']);
        $area = TalentoArea::findOrFail($data['area_id']);
        $equipo = $this->equipos->crear($area, $data['nombre'], auth()->id());

        return response()->json(['id' => $equipo->id, 'estado' => $this->equipos->estado($area)], 201);
    }

    public function renombrar(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['nombre' => 'required|string|max:200']);
        $equipo = TalentoEquipo::findOrFail($id);
        $this->equipos->renombrar($equipo, $data['nombre'], auth()->id());

        return response()->json($this->equipos->estado($equipo->area));
    }

    public function desactivar(int $id): JsonResponse
    {
        $equipo = TalentoEquipo::findOrFail($id);
        $this->equipos->desactivar($equipo, auth()->id());

        return response()->json($this->equipos->estado($equipo->area));
    }

    public function agregar(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['colaborador_id' => 'required|integer']);
        $equipo = TalentoEquipo::findOrFail($id);
        $this->equipos->agregarIntegrante($equipo, TalentoColaborador::findOrFail($data['colaborador_id']), auth()->id());

        return response()->json($this->equipos->estado($equipo->area));
    }

    public function quitar(int $id, int $colaboradorId): JsonResponse
    {
        $equipo = TalentoEquipo::findOrFail($id);
        $this->equipos->quitarIntegrante($equipo, TalentoColaborador::findOrFail($colaboradorId), auth()->id());

        return response()->json($this->equipos->estado($equipo->area));
    }

    public function supervisor(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['colaborador_id' => 'nullable|integer']);
        $area = TalentoArea::findOrFail($id);
        $colaborador = ! empty($data['colaborador_id']) ? TalentoColaborador::findOrFail($data['colaborador_id']) : null;
        $this->equipos->cambiarSupervisor($area, $colaborador, auth()->id());

        return response()->json($this->equipos->estado($area));
    }
}
