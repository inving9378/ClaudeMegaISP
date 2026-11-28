<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Models\DevctlFreeze;
use App\Modules\Addons\Roadmap\Services\Control\CongelamientoAreas;
use App\Modules\Addons\Roadmap\Services\Control\CrecimientoDesarrollo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #2207 — control de crecimiento. Lo que registra son avisos: no frena el despacho. */
class CrecimientoController extends ControlController
{
    private const PRIORIZAR = 'roadmap.control.priorizar';

    // GET /api/roadmap/control/crecimiento?dias=
    public function show(Request $request, CrecimientoDesarrollo $crecimiento): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $d = $request->validate(['dias' => ['nullable', 'integer', Rule::in([7, 30, 90])]]);
        $priorizar = $request->user()->can(self::PRIORIZAR);

        return response()->json(['ok' => true] + $crecimiento->informe((int) ($d['dias'] ?? 30)) + [
            'alcances' => $priorizar ? $crecimiento->alcances() : null,
            'puede'    => ['priorizar' => $priorizar],
        ]);
    }

    // POST /api/roadmap/control/priorizacion/controles
    public function crear(Request $request, CongelamientoAreas $controles): JsonResponse
    {
        $this->exigir(self::PRIORIZAR);
        $this->exigirPersona($request);

        $d = $request->validate([
            'clase'           => ['required', Rule::in(DevctlFreeze::CLASES)],
            'component_id'    => ['nullable', 'integer', 'exists:devctl_components,id'],
            'area'            => ['nullable', Rule::in(array_keys(CongelamientoAreas::areas()))],
            'limite_en_curso' => ['nullable', 'integer', 'between:0,500'],
            'motivo'          => ['required', 'string', 'min:3', 'max:2000'],
            'hasta'           => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        return response()->json(['ok' => true, 'id' => $controles->crear($d, $request->user())->id], 201);
    }

    // POST /api/roadmap/control/priorizacion/controles/{id}/excepciones
    public function exceptuar(Request $request, int $id, CongelamientoAreas $controles): JsonResponse
    {
        $this->exigir(self::PRIORIZAR);
        $this->exigirPersona($request);

        $d = $request->validate([
            'item_id' => ['required', 'integer', 'min:1'],
            'motivo'  => ['required', 'string', 'min:3', 'max:2000'],
            'hasta'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $e = $controles->exceptuar(
            DevctlFreeze::query()->findOrFail($id), $d['item_id'], $d['motivo'], $d['hasta'] ?? null, $request->user()
        );

        return response()->json(['ok' => true, 'id' => $e->id], 201);
    }

    // POST /api/roadmap/control/priorizacion/controles/{id}/levantamiento
    public function levantar(Request $request, int $id, CongelamientoAreas $controles): JsonResponse
    {
        $this->exigir(self::PRIORIZAR);
        $this->exigirPersona($request);

        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:2000']]);
        $controles->levantar(DevctlFreeze::query()->findOrFail($id), $d['motivo'], $request->user()->id);

        return response()->json(['ok' => true]);
    }
}
