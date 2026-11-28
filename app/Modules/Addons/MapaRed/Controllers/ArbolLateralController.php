<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\MapaRed\Services\ArbolLateralService;
use Illuminate\Http\Request;

/** #1948 — endpoints de solo lectura del árbol lateral (conteos, hijos bajo pedido, grupos). */
class ArbolLateralController extends Controller
{
    public function __construct(private ArbolLateralService $svc)
    {
    }

    public function conteos()
    {
        return response()->json($this->svc->conteosPorNivel());
    }

    public function hijos(Request $r)
    {
        $d = $r->validate(['parent_key' => 'nullable|string|max:60', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1']);

        return response()->json($this->svc->hijos($d['parent_key'] ?? 'root-node', (int) ($d['page'] ?? 1), (int) ($d['per_page'] ?? 50)));
    }

    public function grupos(Request $r)
    {
        $d = $r->validate(['agrupar' => 'required|in:'.implode(',', ArbolLateralService::AGRUPACIONES), 'q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1']);

        return response()->json($this->svc->grupos($d['agrupar'], $d['q'] ?? null, (int) ($d['page'] ?? 1), (int) ($d['per_page'] ?? 50)));
    }

    public function elementos(Request $r, string $agrupar, string $grupo)
    {
        abort_unless(in_array($agrupar, ArbolLateralService::AGRUPACIONES, true), 404);
        abort_unless($grupo === 'sin' || ctype_digit($grupo), 404);
        $d = $r->validate(['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1']);

        return response()->json($this->svc->elementosDeGrupo($agrupar, $grupo === 'sin' ? null : (int) $grupo, (int) ($d['page'] ?? 1), (int) ($d['per_page'] ?? 100)));
    }
}
