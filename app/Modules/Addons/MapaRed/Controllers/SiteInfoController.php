<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteInfo;
use App\Modules\Addons\MapaRed\Models\MapaRedTipoSite;
use App\Modules\Addons\MapaRed\Support\DisposicionRack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * #1397 (M-S1) — pestaña «Información» del site: GET devuelve la ficha, los tipos y la ocupación de
 * racks (pocas consultas, sin N+1); PUT guarda ficha + nombre/descripción/colores + punto del marcador.
 * Permiso de escritura: middleware `mapa_red.escribe:elemento-edit` en la ruta (#1336).
 */
class SiteInfoController extends Controller
{
    public function show(int $site): JsonResponse
    {
        return response()->json($this->payload($this->site($site)));
    }

    public function update(Request $request, int $site): JsonResponse
    {
        $layer = $this->site($site);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'estado' => ['required', Rule::in(MapaRedSiteInfo::ESTADOS)],
            'tipo_id' => ['nullable', 'integer', Rule::exists('mapared_tipos_site', 'id')],
            'direccion' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'largo_m' => ['nullable', 'numeric', 'min:0.5', 'max:500'],
            'ancho_m' => ['nullable', 'numeric', 'min:0.5', 'max:500'],
            'holgura_m' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'color' => ['nullable', 'string', 'max:20'],
            'icon_color' => ['nullable', 'string', 'max:20'],
        ]);

        DB::transaction(function () use ($layer, $d) {
            $data = (array) ($layer->data ?? []);
            $data['name'] = $d['name'];
            $data['description'] = $d['description'] ?? null;
            $layer->data = $data;
            $layer->text = $d['name'];
            foreach (['color', 'icon_color'] as $c) {
                if (! empty($d[$c])) {
                    $layer->{$c} = $d[$c];
                }
            }
            if (isset($d['lat'], $d['lng'])) {
                $layer->coords = ['lat' => (float) $d['lat'], 'lng' => (float) $d['lng']];
                $layer->lat = round((float) $d['lat'], 7);
                $layer->lng = round((float) $d['lng'], 7);
            }
            $layer->save();

            MapaRedSiteInfo::updateOrCreate(['layer_id' => $layer->id], [
                'estado' => $d['estado'],
                'tipo_id' => $d['tipo_id'] ?? null,
                'direccion' => $d['direccion'] ?? null,
                'largo_m' => $d['largo_m'] ?? null,
                'ancho_m' => $d['ancho_m'] ?? null,
                'holgura_m' => $d['holgura_m'] ?? 1,
            ]);
        });

        return response()->json($this->payload($layer->fresh()));
    }

    private function site(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_unless($layer->dialog === 'site', 404, 'Ese elemento no es un site.');

        return $layer;
    }

    private function payload(MapaRedLayer $layer): array
    {
        $info = MapaRedSiteInfo::where('layer_id', $layer->id)->first();
        $coords = (array) ($layer->coords ?? []);
        $capacidadBase = DisposicionRack::paraPantalla()['capacidad_rack_u'];

        $racks = MapaRedDevice::where('layer_id', $layer->id)->where('type', 'rack')->orderBy('id')->get();
        $usadas = $racks->isEmpty() ? collect() : MapaRedDevice::whereIn('parent_id', $racks->pluck('id'))
            ->where('type', '!=', 'rack')->get(['parent_id', 'type', 'alto_u', 'data'])->groupBy('parent_id')
            // #2184: el mismo alto con que «Dispositivos y conexiones» dibuja cada equipo, tenga o no U guardadas.
            ->map(fn ($g) => (int) $g->sum(fn ($e) => DisposicionRack::alto($e)));

        return [
            'id' => $layer->id,
            'name' => $layer->data['name'] ?? $layer->text,
            'description' => $layer->data['description'] ?? null,
            'color' => $layer->color,
            'icon_color' => $layer->icon_color,
            'lat' => $coords['lat'] ?? null,
            'lng' => $coords['lng'] ?? null,
            'estado' => $info->estado ?? 'activo',
            'tipo_id' => $info->tipo_id ?? null,
            'direccion' => $info->direccion ?? null,
            'largo_m' => $info->largo_m ?? null,
            'ancho_m' => $info->ancho_m ?? null,
            'holgura_m' => $info->holgura_m ?? 1.0,
            'tipos' => MapaRedTipoSite::where('activo', true)->orderBy('id')->get(['id', 'nombre']),
            'racks' => $racks->values()->map(fn ($r) => [
                'id' => $r->id,
                'nombre' => $r->name,
                'usadas_u' => (int) ($usadas[$r->id] ?? 0),
                'total_u' => $r->capacidad_u ?: $capacidadBase,
            ]),
        ];
    }
}
