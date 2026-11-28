<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Support\AsignacionesHilo;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Support\EntradasCables;
use App\Modules\Addons\MapaRed\Support\TroncalesDeDucto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** #1976 — entradas del site con varios cables. Contrato: docs/mapared/contrato-entradas-cables.md. */
class EntradasCablesController extends Controller
{
    public function index(int $site): JsonResponse
    {
        $this->site($site);

        return response()->json(EntradasCables::listar($site));
    }

    /** #1990/#2060 — troncales dibujadas cerca del punto del ducto en la pared, o por nombre (`q`). */
    public function troncalesCercanas(Request $request, int $site, int $entrada): JsonResponse
    {
        $layer = $this->site($site);
        $e = MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($entrada);
        $d = $request->validate(['radio_m' => ['nullable', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:100']]);
        $r = TroncalesDeDucto::listar($layer, $e, isset($d['radio_m']) ? (int) $d['radio_m'] : null, $d['q'] ?? null);
        abort_if($r === null, 422, 'El site no tiene coordenadas.');

        return response()->json($r);
    }

    public function agregar(Request $request, int $site, int $entrada): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['cable_id' => ['required_without:ruta_id', 'integer'], 'ruta_id' => ['nullable', 'integer']]);

        return response()->json(['entrada' => isset($d['cable_id'])
            ? EntradasCables::agregar($site, $entrada, (int) $d['cable_id'])
            : EntradasCables::agregarRuta($site, $entrada, (int) $d['ruta_id'])]);
    }

    public function vistaPrevia(int $site, int $entrada, int $cable): JsonResponse
    {
        $this->site($site);

        return response()->json(EntradasCables::vistaPrevia($site, $entrada, $cable));
    }

    public function quitar(Request $request, int $site, int $entrada, int $cable): JsonResponse
    {
        $this->site($site);
        $request->validate(['confirmar' => ['required', 'accepted']]);
        $r = EntradasCables::quitar($site, $entrada, $cable, $request->user()?->id);

        return response()->json(['desconectados' => $r['desconectados'], 'entrada' => EntradasCables::entrada($site, $entrada),
            'deshacer' => $r['token'], 'deshacer_segundos' => AsignacionesHilo::DESHACER_SEGUNDOS]);
    }

    /** #1983 — mover un cable a otra entrada del site. */
    public function mover(Request $request, int $site, int $entrada, int $cable): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['destino_id' => ['required', 'integer']]);

        return response()->json(EntradasCables::mover($site, $entrada, $cable, $d['destino_id']));
    }

    /** #1983 — vista previa del borrado de una entrada (qué hilos se desconectan). */
    public function vistaPreviaBorrado(int $site, int $entrada): JsonResponse
    {
        $this->site($site);

        return response()->json(EntradasCables::vistaPreviaBorrado($site, $entrada));
    }

    private function site(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_if($layer->dialog !== 'site', 404, 'Solo los sites tienen entradas.');

        return $layer;
    }
}
