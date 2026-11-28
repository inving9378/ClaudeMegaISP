<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedRutaRejilla;
use App\Modules\Addons\MapaRed\Models\MapaRedSiteEntrada;
use App\Modules\Addons\MapaRed\Support\TroncalesSite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** #1400 (M-S4) — troncales del site (vista frente/atrás). Escritura con `mapa_red.escribe:contenido-site`. */
class SiteTroncalesController extends Controller
{
    public function index(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['cara' => ['nullable', 'in:' . implode(',', TroncalesSite::CARAS)]]);

        return response()->json(['troncales' => TroncalesSite::listar($site, $d['cara'] ?? null)]);
    }

    /** Marca una ruta persistida (M-S2) como troncal de una entrada, o la desmarca con entrada_id = null. */
    public function vincular(Request $request, int $site): JsonResponse
    {
        $this->site($site);
        $d = $request->validate(['connection_id' => ['required', 'integer'], 'entrada_id' => ['nullable', 'integer']]);
        $ruta = MapaRedRutaRejilla::where('layer_id', $site)->where('connection_id', $d['connection_id'])->firstOrFail();
        if (! empty($d['entrada_id'])) {
            MapaRedSiteEntrada::where('layer_id', $site)->findOrFail($d['entrada_id']);
        }
        $ruta->update(['entrada_id' => $d['entrada_id'] ?? null]);

        return response()->json(['troncales' => TroncalesSite::listar($site)]);
    }

    private function site(int $id): MapaRedLayer
    {
        $layer = MapaRedLayer::findOrFail($id);
        abort_if($layer->dialog !== 'site', 404, 'Solo los sites tienen troncales.');

        return $layer;
    }
}
