<?php

namespace App\Modules\Addons\MapaRed\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #3101 — deja en la bitácora (activity_log, log_name `mapared-vista`) qué vista del mapa abrió
 * cada quien. No escribe nada del mapa, por eso basta con poder verlo. Solo ids, nunca nombres.
 */
class VistaRegistroController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'modo' => ['required', 'in:todo,zona'],
            'zonas' => ['array', 'max:1000'],
            'zonas.*' => ['integer'],
            'filtros' => ['array'],
            'filtros.tipos' => ['array', 'max:20'],
            'filtros.tipos.*' => ['string', 'max:40'],
            'filtros.proyecto' => ['nullable', 'integer'],
            'filtros.estado' => ['nullable', 'string', 'max:40'],
            'filtros.desde' => ['nullable', 'date_format:Y-m-d'],
            'filtros.hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $registro = activity('mapared-vista')->causedBy($request->user())->withProperties($datos)->log('Vista del mapa');

        return response()->json([
            'por' => $request->user()->name,
            'en' => ($registro?->created_at ?? now())->toIso8601String(),
        ]);
    }
}
