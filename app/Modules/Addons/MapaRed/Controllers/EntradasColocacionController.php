<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use App\Modules\Addons\MapaRed\Support\LayerConfig;
use App\Modules\Addons\MapaRed\Support\NumeroEntradas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * #2177 — lado y orden de las entradas de una caja y su capacidad; #3277 agrega una entrada libre. Nunca toca el número de la entrada,
 * así que las fusiones y cortes siguen al cable.
 */
class EntradasColocacionController extends Controller
{
    use LayerConfig;

    public function update(Request $request, int $id)
    {
        $caja = MapaRedLayer::findOrFail($id);
        $datos = $request->validate([
            'izq' => ['present_with:der', 'array'],
            'izq.*' => ['integer'],
            'der' => ['present_with:izq', 'array'],
            'der.*' => ['integer'],
            'capacidad_entradas' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
            // #3277 — una entrada libre más en la caja (sin cable).
            'agregar_entrada' => ['sometimes', 'accepted'],
        ]);

        DB::transaction(function () use ($caja, $datos) {
            if (isset($datos['izq'])) {
                $pedidas = array_map('intval', [...$datos['izq'], ...$datos['der']]);
                $propias = MapaRedLayerRoute::where('layer_id', $caja->id)->lockForUpdate()->pluck('id')->map(fn ($v) => (int) $v)->all();
                sort($pedidas);
                sort($propias);
                abort_unless($pedidas === $propias, 422, 'Las entradas de la caja cambiaron. Actualiza y vuelve a intentarlo.');
                foreach (['izq', 'der'] as $lado) {
                    foreach (array_values($datos[$lado]) as $i => $entrada) {
                        MapaRedLayerRoute::whereKey($entrada)->update(['lado' => $lado, 'orden' => $i + 1]);
                    }
                }
            }
            if (isset($datos['agregar_entrada'])) {
                abort_unless(in_array($caja->dialog, NumeroEntradas::CAJAS, true), 422, 'Solo las cajas tienen entradas fijas.');
                $actual = MapaRedLayer::whereKey($caja->id)->lockForUpdate()->firstOrFail();
                $total = NumeroEntradas::deCaja($actual, MapaRedLayerRoute::where('layer_id', $caja->id)->pluck('input'));
                abort_if($total >= 99, 422, 'La caja ya tiene el máximo de entradas.');
                DB::table('mapared_layers')->where('id', $caja->id)->update(['inputs' => $total + 1]);
            }
            if (array_key_exists('capacidad_entradas', $datos)) {
                DB::table('mapared_layers')->where('id', $caja->id)->update(['capacidad_entradas' => $datos['capacidad_entradas']]);
            }
        });

        return $this->layerConfig($caja->refresh());
    }
}
