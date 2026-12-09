<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCoverageArea;
use App\Modules\Addons\MapaRed\Services\MapaRedCoberturaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * #2530 (Z2) — vista de SOLO zonas de cobertura para el rol Vendedor, separada del mapa de red.
 * Permiso `mapared.zona_cobertura.view` (config/route_permission.php → /zonas-cobertura/**).
 *
 * Filtrado EN EL SERVIDOR: `zonas()` arma cada respuesta con una lista blanca (nombre, estado,
 * color y geometría) de las zonas activas y publicadas; nunca ids, borradores, región de origen,
 * ni nada de la red. `consultar()` reutiliza la regla de #1159 y contesta solo {cobertura, distancia_m}.
 */
class ZonasCoberturaVistaController extends Controller
{
    public function index(): View
    {
        return view('addon-mapa-red::zonas-cobertura');
    }

    public function zonas()
    {
        $features = MapaRedCoverageArea::query()->activas()->publicadas()
            ->orderBy('nombre')->orderBy('id')
            ->get(['id', 'nombre', 'estado', 'color', 'polygon'])
            ->map(function (MapaRedCoverageArea $a) {
                $f = $a->toGeoJsonFeature();

                return [
                    'type' => 'Feature',
                    'geometry' => $f['geometry'],
                    'properties' => [
                        'nombre' => $a->nombre,
                        'estado' => $a->estado ?? 'con_servicio',
                        'color' => $a->color,
                    ],
                ];
            })->values();

        return response()->json(['type' => 'FeatureCollection', 'features' => $features])
            ->header('Cache-Control', 'no-store');
    }

    public function consultar(Request $request, MapaRedCoberturaService $service)
    {
        $v = Validator::make($request->query(), [
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);
        if ($v->fails()) {
            return response()->json(['error' => 'parametros_invalidos'], 422);
        }

        $r = $service->consultarPunto((float) $request->query('lat'), (float) $request->query('lng'));
        $distancia = $r['nap_mas_cercana']['distancia_metros'] ?? null;

        return response()->json([
            'cobertura' => (bool) $r['cobertura'],
            'distancia_m' => $distancia === null ? null : (int) round($distancia),
        ])->header('Cache-Control', 'no-store');
    }
}
