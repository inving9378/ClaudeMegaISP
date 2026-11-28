<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedHistorial;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Nomenclatura\NumeroCaja;
use App\Modules\Addons\MapaRed\Services\CajasZonaPropuestaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** #1650 — pendientes de nombre de caja (propuesta de solo lectura) y cambio de UN nombre por llamada. */
class CajasNombreController extends Controller
{
    public function pendientes(Request $request, CajasZonaPropuestaService $svc): JsonResponse
    {
        return response()->json($svc->pendientes(max(1, (int) $request->query('pagina', 1)), min(100, max(1, (int) $request->query('por_pagina', 50)))));
    }

    /** Propuesta de una caja bajo pedido (solo lectura): inferir su zona recorre la ruta de luz. */
    public function propuesta(int $layerId, CajasZonaPropuestaService $svc): JsonResponse
    {
        $capa = MapaRedLayer::withoutGlobalScopes()->find($layerId);
        if (! $capa || $capa->type !== 'marker' || ! in_array($capa->dialog, ['service_box', 'junction_box'], true)) {
            return response()->json(['message' => 'Solo una caja de servicio o de empalme tiene propuesta de nombre.'], 422);
        }

        return response()->json($svc->propuesta($layerId));
    }

    public function nombre(Request $request, int $layerId, CajasZonaPropuestaService $svc): JsonResponse
    {
        $v = $request->validate(['nombre' => ['required', 'string', 'max:40']]);
        $nombre = strtoupper(trim($v['nombre']));
        if ((new NumeroCaja())->reconocer($nombre) === null) {
            return response()->json(['message' => 'El nombre debe tener el formato Z{zona}C{caja} (por ejemplo Z12C3).'], 422);
        }
        $capa = MapaRedLayer::withoutGlobalScopes()->find($layerId);
        if (! $capa || $capa->type !== 'marker' || ! in_array($capa->dialog, ['service_box', 'junction_box'], true)) {
            return response()->json(['message' => 'Solo una caja de servicio o de empalme se renombra aquí.'], 422);
        }
        if (($otra = $svc->choque($layerId, $nombre)) !== null) {
            return response()->json(['message' => 'Ese número ya lo usa otra caja de la zona.', 'caja_id' => $otra], 409);
        }
        $data = is_array($capa->data) ? $capa->data : [];
        $antes = $data['name'] ?? null;
        $data['name'] = $nombre;
        $capa->data = $data;
        $capa->text = $nombre;
        $capa->save();
        MapaRedHistorial::registrarEdicion(MapaRedLayer::class, $capa->id, 'name', $antes, $nombre);

        return response()->json(['caja_id' => $capa->id, 'nombre' => $nombre, 'anterior' => $antes]);
    }
}
