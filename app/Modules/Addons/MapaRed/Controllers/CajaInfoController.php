<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedCajaInfo;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * #2410 (F2a de #2387) — ficha de la caja de empalme: GET la lee (defaults si no hay fila), PUT la guarda
 * (upsert en transacción + un renglón de mapared_historial por campo cambiado). 404 si el layer no es
 * junction_box. Permiso de escritura: `mapa_red.escribe:caja-info` (maps_junction_box_edit) en la ruta.
 */
class CajaInfoController extends Controller
{
    public function show(int $caja): JsonResponse
    {
        return response()->json($this->payload($this->caja($caja)));
    }

    public function update(Request $request, int $caja): JsonResponse
    {
        $layer = $this->caja($caja);
        $d = $request->validate([
            'estado' => ['required', Rule::in(MapaRedCajaInfo::ESTADOS)],
            'direccion_referencia' => ['nullable', 'string', 'max:255'],
            'montaje' => ['nullable', Rule::in(MapaRedCajaInfo::MONTAJES)],
            'poste' => ['nullable', 'string', 'max:60'],
            'altura_m' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'modelo_id' => ['nullable', 'integer', Rule::exists('mapared_tipo_caja', 'id')],
            'fecha_instalacion' => ['nullable', 'date_format:Y-m-d'],
            'responsable' => ['nullable', 'string', 'max:120'],
            'notas' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($layer, $d) {
            $antes = $this->valores(MapaRedCajaInfo::where('layer_id', $layer->id)->first());
            $info = MapaRedCajaInfo::updateOrCreate(['layer_id' => $layer->id], collect(MapaRedCajaInfo::CAMPOS)
                ->mapWithKeys(fn ($c) => [$c => $d[$c] ?? null])->all());
            $despues = $this->valores($info->fresh());
            foreach ($despues as $campo => $nuevo) {
                if ((string) ($antes[$campo] ?? '') !== (string) $nuevo) {
                    MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $layer->id, 'caja_info.'.$campo, $antes[$campo] ?? null, $nuevo);
                }
            }
        });

        return response()->json($this->payload($layer));
    }

    private function caja(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_unless($layer->dialog === 'junction_box', 404, 'Ese elemento no es una caja de empalme.');

        return $layer;
    }

    /** Valores por defecto de una caja sin ficha, o los guardados. */
    private function valores(?MapaRedCajaInfo $i): array
    {
        $v = ['estado' => 'activa'];
        foreach (MapaRedCajaInfo::CAMPOS as $c) {
            $v[$c] = $i?->{$c} ?? ($v[$c] ?? null);
        }
        if ($v['fecha_instalacion'] instanceof \DateTimeInterface) {
            $v['fecha_instalacion'] = $v['fecha_instalacion']->format('Y-m-d');
        }

        return $v;
    }

    private function payload(MapaRedLayer $layer): array
    {
        return ['id' => $layer->id]
            + $this->valores(MapaRedCajaInfo::where('layer_id', $layer->id)->first())
            + ['modelos' => DB::table('mapared_tipo_caja')->orderBy('id')->get(['id', 'nombre'])];
    }
}
