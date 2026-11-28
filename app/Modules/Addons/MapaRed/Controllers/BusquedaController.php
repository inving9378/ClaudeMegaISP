<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\BuscadorArbolService;
use Illuminate\Http\Request;

/**
 * #2057 — único endpoint de búsqueda del Mapa de Red (reemplaza la respuesta por grupos de MR-22).
 * La ruta ya exige `mapa_red_view`; los clientes y sus enlaces salen solo con `client_view_client`.
 */
class BusquedaController extends Controller
{
    public const PERMISO_CLIENTES = 'client_view_client';

    public function buscar(Request $request, BuscadorArbolService $buscador)
    {
        $d = $request->validate([
            'q' => 'nullable|string|max:80',
            'grupo' => 'nullable|in:'.implode(',', BuscadorArbolService::GRUPOS),
            'page' => 'nullable|integer|min:1|max:50',
        ]);

        return response()->json($buscador->buscar(
            (string) ($d['q'] ?? ''),
            (bool) $request->user()?->can(self::PERMISO_CLIENTES),
            $d['grupo'] ?? null,
            (int) ($d['page'] ?? 1),
        ));
    }
}
