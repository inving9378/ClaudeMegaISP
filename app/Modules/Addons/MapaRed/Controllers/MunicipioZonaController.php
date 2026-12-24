<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\ElementosDeZonaService;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #3122 (fase 2 de #3098) — municipio de las regiones-zona del mapa (mapared_layers,
 * dialog=region). Zona y municipio siempre por id; el nombre es solo etiqueta.
 */
class MunicipioZonaController extends Controller
{
    /** Regiones-zona con su municipio (o null). `?municipality_id=` filtra por municipio. */
    public function index(Request $request): JsonResponse
    {
        $filtro = $request->validate(['municipality_id' => ['nullable', 'integer']]);

        $zonas = $this->zonas()
            ->when($filtro['municipality_id'] ?? null, fn ($q, $id) => $q->where('l.municipality_id', $id))
            ->orderBy('l.id')
            ->get();

        return response()->json(['zonas' => $zonas->map(fn ($z) => $this->presentar($z))->values()]);
    }

    /**
     * Municipios que tienen al menos una región-zona, con cuántas. Con `?todos=1`, el catálogo
     * completo con su estado (#3191: para poder asignar el primero en la ficha).
     */
    public function municipios(Request $request): JsonResponse
    {
        if ($request->boolean('todos')) {
            return response()->json(['municipios' => DB::table('municipalities as m')
                ->leftJoin('states as s', 's.id', '=', 'm.state_id')
                ->orderBy('m.name')->orderBy('s.name')->orderBy('m.id')
                ->get(['m.id', 'm.name', 'm.state_id', 's.name as estado'])]);
        }

        $municipios = DB::table('mapared_layers as l')
            ->join('municipalities as m', 'm.id', '=', 'l.municipality_id')
            ->where('l.dialog', 'region')
            ->groupBy('m.id', 'm.name', 'm.state_id')
            ->orderBy('m.name')->orderBy('m.id')
            ->get(['m.id', 'm.name', 'm.state_id', DB::raw('COUNT(*) as zonas')]);

        return response()->json(['municipios' => $municipios]);
    }

    /** #3100 — elementos dentro de las zonas elegidas, para los conteos y filtros del mapa. */
    public function elementos(Request $request, ElementosDeZonaService $servicio): JsonResponse
    {
        $datos = $request->validate(['zonas' => ['required', 'array', 'max:1000'], 'zonas.*' => ['integer']]);

        return response()->json(['elementos' => $servicio->elementos(array_map('intval', $datos['zonas']))]);
    }

    /** Asigna (o quita, con null) el municipio de una región-zona. */
    public function update(Request $request, int $id): JsonResponse
    {
        PermisoEscritura::exigirElemento('region', 'edit');

        $datos = $request->validate([
            'municipality_id' => ['present', 'nullable', 'integer', 'exists:municipalities,id'],
        ]);
        $nuevo = isset($datos['municipality_id']) ? (int) $datos['municipality_id'] : null;

        DB::transaction(function () use ($id, $nuevo) {
            $zona = MapaRedLayer::where('dialog', 'region')->lockForUpdate()->findOrFail($id);
            $antes = $zona->municipality_id === null ? null : (int) $zona->municipality_id;

            if ($antes === $nuevo) {
                return;
            }

            $zona->municipality_id = $nuevo;
            $zona->save();
            MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $zona->id, 'municipality_id', $antes, $nuevo);
        });

        return response()->json(['zona' => $this->presentar($this->zonas()->where('l.id', $id)->first())]);
    }

    /** Consulta plana: el modelo completo arrastra relaciones y atributos calculados que aquí sobran. */
    private function zonas()
    {
        return DB::table('mapared_layers as l')
            ->leftJoin('municipalities as m', 'm.id', '=', 'l.municipality_id')
            ->where('l.dialog', 'region')
            ->select('l.id', 'l.project_id', 'l.data', 'l.text', 'l.municipality_id', 'm.name as municipio_nombre');
    }

    private function presentar(object $zona): array
    {
        $data = json_decode($zona->data ?? '', true);

        return [
            'id' => (int) $zona->id,
            'project_id' => $zona->project_id === null ? null : (int) $zona->project_id,
            'nombre' => $data['name'] ?? $zona->text,
            'municipality_id' => $zona->municipality_id === null ? null : (int) $zona->municipality_id,
            'municipio' => $zona->municipio_nombre,
        ];
    }
}
