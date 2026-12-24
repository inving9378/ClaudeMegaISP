<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #3251 — puerto PON de una región-zona del mapa. El vínculo se captura a mano y es por id; nunca se
 * deduce del nombre: sin renglón, la región queda sin puerto.
 */
class RegionPuertoPonController extends Controller
{
    private const TABLA = 'mapared_layer_pon_port';

    /** Todos los puertos PON de las OLT del mapa, para el selector. */
    public function puertos(): JsonResponse
    {
        $puertos = $this->puertosPon()->orderBy('s.id')->orderBy('d.id')->orderBy('p.card')->orderBy('p.id')->get();

        return response()->json(['puertos' => $puertos->map(fn ($p) => $this->presentar($p))->values()]);
    }

    /** Puerto ligado a la región, o null. */
    public function show(int $id): JsonResponse
    {
        MapaRedLayer::query()->where('dialog', 'region')->findOrFail($id, ['id']);

        return response()->json(['puerto' => $this->puertoDe($id)]);
    }

    /** Liga (o quita, con null) el puerto PON de una región-zona. */
    public function update(Request $request, int $id): JsonResponse
    {
        PermisoEscritura::exigirElemento('region', 'edit');

        $datos = $request->validate(['device_port_id' => ['present', 'nullable', 'integer']]);
        $nuevo = isset($datos['device_port_id']) ? (int) $datos['device_port_id'] : null;

        if ($nuevo !== null && ! $this->puertosPon()->where('p.id', $nuevo)->exists()) {
            return response()->json(['message' => 'Ese puerto no es un puerto PON de una OLT del mapa.'], 422);
        }

        DB::transaction(function () use ($id, $nuevo) {
            MapaRedLayer::query()->where('dialog', 'region')->lockForUpdate()->findOrFail($id, ['id']);
            $antes = DB::table(self::TABLA)->where('layer_id', $id)->value('device_port_id');
            $antes = $antes === null ? null : (int) $antes;

            if ($antes === $nuevo) {
                return;
            }

            if ($nuevo === null) {
                DB::table(self::TABLA)->where('layer_id', $id)->delete();
            } else {
                $ahora = now();
                DB::table(self::TABLA)->upsert(
                    [['layer_id' => $id, 'device_port_id' => $nuevo, 'created_at' => $ahora, 'updated_at' => $ahora]],
                    ['layer_id'],
                    ['device_port_id', 'updated_at']
                );
            }
            MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $id, 'device_port_id', $antes, $nuevo);
        });

        return response()->json(['puerto' => $this->puertoDe($id)]);
    }

    /** Null también si el puerto ligado ya no existe o dejó de ser PON. */
    private function puertoDe(int $regionId): ?array
    {
        $puerto = $this->puertosPon()
            ->join(self::TABLA . ' as v', 'v.device_port_id', '=', 'p.id')
            ->where('v.layer_id', $regionId)
            ->first();

        return $puerto ? $this->presentar($puerto) : null;
    }

    private function puertosPon(): Builder
    {
        return DB::table('mapared_devices_ports as p')
            ->join('mapared_devices as d', 'd.id', '=', 'p.device_id')
            ->leftJoin('mapared_layers as s', 's.id', '=', 'd.layer_id')
            ->where('d.type', 'olt')
            ->where('p.type', 'out')
            ->select('p.id', 'p.name', 'p.card', 'p.zone', 'd.name as equipo', 's.text as site', 's.data as site_data');
    }

    private function presentar(object $p): array
    {
        $data = json_decode($p->site_data ?? '', true) ?: [];

        return [
            'id' => (int) $p->id,
            'puerto' => $p->name,
            'tarjeta' => $p->card === null ? null : (int) $p->card,
            'zona' => $p->zone ? ($data['zonas']['codigo'] ?? '') . $p->zone : null,
            'equipo' => $p->equipo,
            'site' => $data['name'] ?? $p->site,
        ];
    }
}
