<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Services\ZonaResolverService;
use Illuminate\Http\Request;

/**
 * #2439 — herramienta «Ducto y túnel» de la barra nueva del Mapa de Red.
 *
 * Mismo patrón que DropAltaRapidaController: una polilínea dibujada a mano que se guarda como
 * MapaRedLayer (SIN tabla nueva ni migración). El subtipo (ducto|tunel) vive en data.subtipo;
 * dialog='ducto_tunel'. «Agregar cable al ducto» (#2060) sigue operando sobre las entradas
 * (mapared_site_entradas) del site: este trazo es la canalización dibujada en el mapa.
 *
 * Zona/proyecto por el punto medio del trazo (ZonaResolverService) — 422 si no hay zona.
 * Nombre: Ducto-{ZONA}-{N} / Tunel-{ZONA}-{N}, N = correlativo por zona y subtipo.
 */
class DuctoTunelAltaRapidaController extends Controller
{
    public const SUBTIPOS = ['ducto' => ['Ducto', '#8d6e63', 4], 'tunel' => ['Tunel', '#455a64', 6]];

    public function __construct(private ZonaResolverService $zonaResolver)
    {
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'puntos' => 'required|array|min:2',
            'puntos.*.lat' => 'required|numeric',
            'puntos.*.lng' => 'required|numeric',
            'subtipo' => 'required|in:ducto,tunel',
        ]);

        $puntos = array_values($data['puntos']);
        [$etiqueta, $color, $grosor] = self::SUBTIPOS[$data['subtipo']];
        $medio = $puntos[(int) floor((count($puntos) - 1) / 2)];

        $zonaInfo = $this->zonaResolver->resolverPorPunto((float) $medio['lat'], (float) $medio['lng']);
        if (!$zonaInfo || !$zonaInfo['zona']) {
            return response()->json([
                'message' => 'No se pudo resolver una zona para este trazo: no hay ningún cable '
                    . 'cerca de su punto medio (radio ' . ZonaResolverService::RADIO_METROS_DEFAULT . 'm). '
                    . 'Acércate a un cable existente.',
            ], 422);
        }

        $prefijo = "{$etiqueta}-{$zonaInfo['zona']}-";
        $siguiente = MapaRedLayer::where('dialog', 'ducto_tunel')->where('text', 'like', $prefijo . '%')->count() + 1;
        $nombre = $prefijo . $siguiente;

        $layer = MapaRedLayer::create([
            'project_id' => $zonaInfo['proyecto_id'],
            'classification' => 'project',
            'type' => 'polyline',
            'route' => 'ductos',
            'dialog' => 'ducto_tunel',
            'text' => $nombre,
            'label' => 'name',
            'icon' => 'mdi-tunnel',
            'color' => $color,
            'weight' => $grosor,
            'coords' => array_map(
                fn ($p) => ['lat' => (float) $p['lat'], 'lng' => (float) $p['lng']],
                $puntos
            ),
            'data' => ['name' => $nombre, 'description' => null, 'subtipo' => $data['subtipo']],
        ]);

        return response()->json([
            'layer' => $layer->fresh(),
            'nombre_generado' => $nombre,
            'zona' => $zonaInfo['zona'],
            'proyecto_id' => $zonaInfo['proyecto_id'],
        ], 201);
    }
}
