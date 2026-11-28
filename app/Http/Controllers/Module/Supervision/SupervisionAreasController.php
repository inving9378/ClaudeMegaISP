<?php

namespace App\Http\Controllers\Module\Supervision;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Supervisión S1c (#1877): catálogo de áreas + asignar/quitar áreas a un supervisor.
 * Las áreas son etiquetas informativas: no dan privilegios (el alcance lo da el equipo, S0).
 * Desactivar = activo=false (nunca borrado físico).
 */
class SupervisionAreasController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['areas' => DB::table('supervision_areas')->orderBy('nombre')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate(['nombre' => 'required|string|max:100']);
        $slug = Str::slug($datos['nombre']);
        if ($slug === '' || DB::table('supervision_areas')->where('slug', $slug)->exists()) {
            return response()->json(['message' => 'Ya existe un área con ese nombre.'], 422);
        }
        $id = DB::table('supervision_areas')->insertGetId([
            'nombre' => trim($datos['nombre']), 'slug' => $slug, 'activo' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->bitacora('Área de supervisión creada', $id, ['nombre' => $datos['nombre']]);
        return response()->json(['id' => $id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $area = DB::table('supervision_areas')->find($id);
        if (! $area) {
            return response()->json(['message' => 'El área no existe.'], 404);
        }
        $datos = $request->validate(['nombre' => 'sometimes|required|string|max:100', 'activo' => 'sometimes|boolean']);
        $cambios = [];
        if (isset($datos['nombre'])) {
            $slug = Str::slug($datos['nombre']);
            if ($slug === '' || DB::table('supervision_areas')->where('slug', $slug)->where('id', '!=', $id)->exists()) {
                return response()->json(['message' => 'Ya existe un área con ese nombre.'], 422);
            }
            $cambios += ['nombre' => trim($datos['nombre']), 'slug' => $slug];
        }
        if (array_key_exists('activo', $datos)) {
            $cambios['activo'] = (bool) $datos['activo'];
        }
        if ($cambios) {
            DB::table('supervision_areas')->where('id', $id)->update($cambios + ['updated_at' => now()]);
            $this->bitacora('Área de supervisión editada', $id, $cambios);
        }
        return response()->json(['ok' => true]);
    }

    public function asignar(Request $request, int $supervisor): JsonResponse
    {
        $datos = $request->validate(['area_id' => 'required|integer']);
        if (! User::find($supervisor)) {
            return response()->json(['message' => 'El supervisor no existe.'], 404);
        }
        $area = DB::table('supervision_areas')->find($datos['area_id']);
        if (! $area) {
            return response()->json(['message' => 'El área no existe.'], 404);
        }
        if (! $area->activo) {
            return response()->json(['message' => "El área «{$area->nombre}» está desactivada; actívala antes de asignarla."], 422);
        }
        DB::table('supervision_supervisor_areas')->updateOrInsert(
            ['supervisor_user_id' => $supervisor, 'area_id' => $area->id],
            ['created_at' => now(), 'updated_at' => now()]
        );
        $this->bitacora('Área asignada a supervisor', $area->id, ['supervisor' => $supervisor]);
        return response()->json(['ok' => true]);
    }

    public function quitar(int $supervisor, int $area): JsonResponse
    {
        $n = DB::table('supervision_supervisor_areas')
            ->where('supervisor_user_id', $supervisor)->where('area_id', $area)->delete();
        if ($n) {
            $this->bitacora('Área quitada a supervisor', $area, ['supervisor' => $supervisor]);
        }
        return response()->json(['ok' => true]);
    }

    private function bitacora(string $texto, int $areaId, array $props): void
    {
        activity('supervision')->causedBy(auth()->user())->withProperties($props + ['area_id' => $areaId])->log($texto);
    }
}
