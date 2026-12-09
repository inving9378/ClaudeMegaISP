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
 * #2664: si la zona trae una fecha DD/MM/YYYY (las carpetas de dev se llaman «13/10/2025» o
 * «13/10/2025 GUADALUPE»), en el nombre va en ISO (2025-10-13): sin «/» ni ambigüedad. Los
 * registros ya creados no se renombran; el correlativo cuenta ambos prefijos (viejo y nuevo).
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

        $prefijo = "{$etiqueta}-" . self::zonaParaNombre((string) $zonaInfo['zona']) . '-';
        $prefijoViejo = "{$etiqueta}-{$zonaInfo['zona']}-";
        $siguiente = MapaRedLayer::where('dialog', 'ducto_tunel')
            ->where(fn ($q) => $q->where('text', 'like', $prefijo . '%')->orWhere('text', 'like', $prefijoViejo . '%'))
            ->count() + 1;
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

    /** #2664 — DD/MM/YYYY (fecha válida) → YYYY-MM-DD; el resto de la zona queda igual. */
    public static function zonaParaNombre(string $zona): string
    {
        return preg_replace_callback(
            '~\b(\d{1,2})/(\d{1,2})/(\d{4})\b~',
            fn ($m) => checkdate((int) $m[2], (int) $m[1], (int) $m[3])
                ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])
                : $m[0],
            $zona
        );
    }
}
