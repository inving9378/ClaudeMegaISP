<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedRackUnidadLibre;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use App\Modules\Addons\MapaRed\Support\UnidadesLibresRack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #2183 (de #2156) — bloques de «N U libres» entre los equipos de un rack: no son equipos (no salen en
 * inventario ni en listados). Cada respuesta trae todos los bloques del site. Escribir pide
 * `mapa_red.escribe:contenido-site` (en la ruta) y queda en mapared_historial.
 */
class UnidadesLibresController extends Controller
{
    public function index(int $site): JsonResponse
    {
        MapaRedLayer::findOrFail($site);

        return $this->respuesta($site);
    }

    public function store(Request $request, int $site): JsonResponse
    {
        $datos = $request->validate(['rack_id' => ['required', 'integer']] + $this->reglas());

        return $this->guardar($site, (int) $datos['rack_id'], $datos, null);
    }

    public function update(Request $request, int $site, int $unidad): JsonResponse
    {
        $datos = $request->validate($this->reglas());
        $bloque = MapaRedRackUnidadLibre::findOrFail($unidad);

        return $this->guardar($site, $bloque->rack_id, $datos, $bloque);
    }

    public function destroy(int $site, int $unidad): JsonResponse
    {
        $bloque = MapaRedRackUnidadLibre::findOrFail($unidad);
        if (! $this->rack($site, $bloque->rack_id)) {
            return $this->rechazo('Esas unidades no son de este site.');
        }
        DB::transaction(function () use ($bloque) {
            $antes = UnidadesLibresRack::datos($bloque);
            $bloque->delete();
            MapaRedHistorial::registrarEdicion(MapaRedRackUnidadLibre::class, (int) $bloque->id, 'unidades_libres', $antes, null);
            MapaRedHistorial::registrarEliminacion(MapaRedRackUnidadLibre::class, (int) $bloque->id);
        });

        return $this->respuesta($site);
    }

    private function guardar(int $site, int $rackId, array $datos, ?MapaRedRackUnidadLibre $bloque): JsonResponse
    {
        return DB::transaction(function () use ($site, $rackId, $datos, $bloque) {
            $rack = $this->rack($site, $rackId);
            if (! $rack) {
                return $this->rechazo('Ese rack no es de este site.');
            }
            $etiqueta = trim((string) ($datos['etiqueta'] ?? '')) ?: null;
            $nuevo = ['rack_id' => $rackId, 'unidad_inicial' => (int) $datos['unidad_inicial'], 'cantidad' => (int) $datos['cantidad'], 'etiqueta' => $etiqueta];
            $errores = UnidadesLibresRack::errores($rack, $nuevo['unidad_inicial'], $nuevo['cantidad'], $etiqueta, $bloque?->id);
            if ($errores !== []) {
                return $this->rechazo($errores[0]);
            }
            // Las U de los equipos quedan guardadas como se ven, para que el bloque no se les encime después.
            $this->fijarEquipos($rack);
            if ($bloque === null) {
                UnidadesLibresRack::crear($nuevo);
            } else {
                $antes = UnidadesLibresRack::datos($bloque);
                $bloque->update($nuevo);
                if ($antes !== $nuevo) {
                    MapaRedHistorial::registrarEdicion(MapaRedRackUnidadLibre::class, (int) $bloque->id, 'unidades_libres', $antes, $nuevo);
                }
            }

            return $this->respuesta($site);
        });
    }

    private function fijarEquipos(MapaRedDevice $rack): void
    {
        $equipos = MapaRedDevice::where('parent_id', $rack->id)->lockForUpdate()->get()->keyBy('id');
        $layout = DisposicionRack::layoutEfectivo($equipos->map(fn ($e) => [
            'id' => (int) $e->id, 'type' => (string) $e->type, 'rack_u' => $e->rack_u, 'alto_u' => DisposicionRack::alto($e),
        ])->values()->all(), DisposicionRack::capacidad($rack));

        foreach ($layout as $id => $lugar) {
            $e = $equipos[$id];
            if ($e->rack_u !== null) {
                continue;
            }
            $previo = ['parent_id' => (int) $e->parent_id, 'rack_u' => null, 'alto_u' => $e->alto_u];
            $e->forceFill(['rack_u' => $lugar['rack_u'], 'alto_u' => $lugar['alto_u']])->save();
            MapaRedHistorial::registrarEdicion(MapaRedDevice::class, (int) $id, 'rack_posicion', $previo,
                ['parent_id' => (int) $e->parent_id, 'rack_u' => $lugar['rack_u'], 'alto_u' => $lugar['alto_u']]);
        }
    }

    private function reglas(): array
    {
        return [
            'unidad_inicial' => ['required', 'integer', 'min:1', 'max:999'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'etiqueta' => ['nullable', 'string', 'max:' . UnidadesLibresRack::MAX_ETIQUETA],
        ];
    }

    private function rack(int $site, int $rackId): ?MapaRedDevice
    {
        return MapaRedDevice::where('layer_id', $site)->where('type', 'rack')->lockForUpdate()->find($rackId);
    }

    private function respuesta(int $site): JsonResponse
    {
        return response()->json(['ok' => true, 'unidades' => UnidadesLibresRack::delSite($site)]);
    }

    private function rechazo(string $motivo): JsonResponse
    {
        return response()->json(['message' => $motivo], 422);
    }
}
