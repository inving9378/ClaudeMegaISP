<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedDevice;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Support\EntradasOdfPlan;
use App\Modules\Addons\MapaRed\Support\EntradasOdfPlanException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #1680 (E3) — liga entradas del site con su troncal y un ODF destino (rango de hilos + desfase).
 * Lectura con el permiso de ver el mapa; escritura con `mapa_red.escribe:contenido-site` (sin permisos nuevos).
 */
class EntradasOdfController extends Controller
{
    public function show(int $site, int $device): JsonResponse
    {
        return response()->json(EntradasOdfPlan::resumen($this->odf($site, $device)));
    }

    /** #2050 — el plan de TODOS los ODF del site en una sola llamada (antes, una por equipo). */
    public function delSite(int $site): JsonResponse
    {
        $layer = MapaRedLayer::findOrFail($site);
        abort_if($layer->dialog !== 'site', 404, 'Solo los sites tienen entradas al ODF.');
        $equipos = MapaRedDevice::where('layer_id', $site)->whereIn('type', EntradasOdfPlan::TIPOS_ODF)->orderBy('id')->get();

        return response()->json([
            'equipos' => $equipos->map(fn ($odf) => ['id' => $odf->id, 'plan' => EntradasOdfPlan::resumen($odf)['plan'] ?? []])->values(),
        ]);
    }

    public function update(Request $request, int $site, int $device): JsonResponse
    {
        $odf = $this->odf($site, $device);
        $d = $request->validate([
            'entradas' => ['present', 'array', 'max:200'],
            'entradas.*.entrada_id' => ['required', 'integer'],
            'entradas.*.troncal_layer_id' => ['nullable', 'integer'],
            'entradas.*.etiqueta' => ['nullable', 'string', 'max:120'],
            'entradas.*.hilos' => ['required', 'integer', 'min:1'],
            'entradas.*.desfase' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            return response()->json(EntradasOdfPlan::guardar($odf, $site, $d['entradas']));
        } catch (EntradasOdfPlanException $e) {
            return response()->json(['message' => $e->getMessage()], $e->estado);
        }
    }

    private function odf(int $site, int $device): MapaRedDevice
    {
        $layer = MapaRedLayer::findOrFail($site);
        abort_if($layer->dialog !== 'site', 404, 'Solo los sites tienen entradas al ODF.');
        $odf = MapaRedDevice::where('layer_id', $site)->findOrFail($device);
        abort_if(! in_array($odf->type, EntradasOdfPlan::TIPOS_ODF, true), 422, 'El equipo no es un ODF.');

        return $odf;
    }
}
