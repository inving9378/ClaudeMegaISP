<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Services\Control\MapaDesarrollo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #2204 — mapa jerárquico de solo lectura: un nivel por petición, o los resultados de una búsqueda. */
class MapaController extends ControlController
{
    // GET /api/roadmap/control/mapa?nodo=&page=&por_pagina=&q=&clasificacion=&tipo=&marca=&criticidad=
    public function index(Request $request, MapaDesarrollo $mapa): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $f = $request->validate([
            'nodo'          => ['nullable', 'string', 'max:140', 'regex:/^(raiz|area:.*|(comp|func|tareas|evidencias):\d+)$/u'],
            'page'          => ['nullable', 'integer', 'min:1'],
            'por_pagina'    => ['nullable', 'integer', 'between:10,100'],
            'q'             => ['nullable', 'string', 'max:120'],
            'clasificacion' => ['nullable', Rule::in(DevctlComponent::CLASIFICACIONES)],
            'tipo'          => ['nullable', Rule::in(DevctlComponent::TIPOS)],
            'criticidad'    => ['nullable', Rule::in(DevctlComponent::CRITICIDADES)],
            'marca'         => ['nullable', Rule::in(MapaDesarrollo::MARCAS)],
        ]);

        $pagina = (int) ($f['page'] ?? 1);
        $porPagina = (int) ($f['por_pagina'] ?? 25);
        $filtros = array_filter(
            array_intersect_key($f, array_flip(['q', 'clasificacion', 'tipo', 'criticidad', 'marca'])),
            fn ($v) => $v !== null && $v !== ''
        );

        $nivel = $filtros
            ? $mapa->buscar($filtros, $pagina, $porPagina)
            : $mapa->nivel($f['nodo'] ?? 'raiz', $pagina, $porPagina);
        abort_if($nivel === null, 404, 'Ese nodo no existe en el mapa.');

        return response()->json(['ok' => true, 'busqueda' => (bool) $filtros] + $nivel + [
            // Distinciones que el mapa debe poder mostrar y que hoy ninguna fuente registra.
            'sin_fuente' => MapaDesarrollo::SIN_FUENTE,
        ]);
    }
}
