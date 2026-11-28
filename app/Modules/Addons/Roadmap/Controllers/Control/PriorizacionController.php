<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlPlanStage;
use App\Modules\Addons\Roadmap\Models\DevctlPriorityScore;
use App\Modules\Addons\Roadmap\Services\Control\CalculadoraPrioridad;
use App\Modules\Addons\Roadmap\Services\Control\ConfiguracionPrioridad;
use App\Modules\Addons\Roadmap\Services\Control\PlanMaestro;
use App\Modules\Addons\Roadmap\Services\Control\PrioridadComponentes;
use App\Modules\Addons\Roadmap\Services\Control\SiguienteAccion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * #2206 — prioridades y plan maestro. Leer: roadmap.control.view; calificar y ordenar: .priorizar;
 * cambiar pesos y umbrales: .configurar.
 */
class PriorizacionController extends ControlController
{
    private const PERMISO = 'roadmap.control.priorizar';

    private const HISTORIAL_MAX = 50;

    // GET /api/roadmap/control/plan
    public function plan(Request $request, PlanMaestro $plan): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        return response()->json(['ok' => true] + $plan->panorama() + [
            'catalogos' => $this->catalogos(),
            'puede'     => [
                'priorizar'  => $request->user()->can(self::PERMISO),
                'configurar' => $request->user()->can('roadmap.control.configurar'),
            ],
        ]);
    }

    // GET /api/roadmap/control/componentes/{id}/prioridad
    public function show(
        Request $request, int $id, PrioridadComponentes $prioridades, SiguienteAccion $siguiente, PlanMaestro $plan
    ): JsonResponse {
        $this->exigir('roadmap.control.view');

        $c = DevctlComponent::query()->findOrFail($id);
        $historial = DevctlPriorityScore::query()->where('component_id', $c->id)
            ->orderByDesc('id')->limit(self::HISTORIAL_MAX)->get();
        $declarado = $prioridades->declarado($historial->first());
        $desbloquea = $siguiente->desbloqueos($prioridades->aristas())[$c->id] ?? null;
        $nombres = $plan->nombres($historial->pluck('registrado_por_id')->all());

        return response()->json([
            'ok'        => true,
            'calculo'   => $prioridades->calcular($c, $prioridades->configuracion(), $declarado, $desbloquea),
            'declarado' => $declarado ?: null,
            'etapa_id'  => $c->plan_stage_id,
            'etapas'    => DevctlPlanStage::query()->orderBy('orden')->get(['id', 'nombre', 'congelada']),
            'historial' => $historial->map(fn (DevctlPriorityScore $s) => [
                'id'             => $s->id,
                'fecha'          => $s->created_at?->toIso8601String(),
                'usuario'        => $nombres[$s->registrado_por_id] ?? null,
                'nivel'          => $s->resultado['nivel'] ?? null,
                'puntaje'        => $s->resultado['puntaje'] ?? null,
                'config_version' => $s->resultado['config_version'] ?? null,
                'ajuste_nivel'   => $s->ajuste_nivel,
                'esfuerzo'       => $s->esfuerzo,
                'motivo'         => $s->motivo,
                'explicacion'    => $s->resultado['explicacion'] ?? [],
            ])->all(),
            'catalogos' => $this->catalogos(),
            'puede'     => ['priorizar' => $request->user()->can(self::PERMISO)],
        ]);
    }

    // POST /api/roadmap/control/priorizacion/componentes/{id}
    public function calificar(Request $request, int $id, PrioridadComponentes $prioridades): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $s = $prioridades->registrar(
            DevctlComponent::query()->findOrFail($id),
            $request->only(['factores', 'escalamientos', 'esfuerzo', 'ajuste_nivel', 'motivo']),
            $request->user()->id
        );

        return response()->json(['ok' => true, 'id' => $s->id, 'calculo' => $s->resultado], 201);
    }

    // POST /api/roadmap/control/priorizacion/componentes/{id}/etapa
    public function etapaDeComponente(Request $request, int $id, PlanMaestro $plan): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $cambio = $plan->asignarEtapa(
            DevctlComponent::query()->findOrFail($id), $request->only(['etapa_id']), $request->user()->id
        );

        return response()->json(['ok' => true, 'cambio' => $cambio]);
    }

    // POST /api/roadmap/control/priorizacion/etapas/{id}
    public function etapa(Request $request, int $id, PlanMaestro $plan): JsonResponse
    {
        $this->exigir(self::PERMISO);

        $cambio = $plan->actualizarEtapa(
            DevctlPlanStage::query()->findOrFail($id),
            $request->only(['orden', 'condiciones_avance', 'congelada', 'motivo_congelamiento', 'motivo']),
            $request->user()->id
        );

        return response()->json(['ok' => true, 'cambio' => $cambio]);
    }

    // POST /api/roadmap/control/priorizacion/configuracion
    public function configuracion(Request $request, ConfiguracionPrioridad $configuracion): JsonResponse
    {
        $this->exigir('roadmap.control.configurar');

        $c = $configuracion->crearVersion($request->all(), $request->user()->id);

        return response()->json(['ok' => true, 'version' => $c->version], 201);
    }

    private function catalogos(): array
    {
        return [
            'factores'      => CalculadoraPrioridad::FACTORES,
            'declarables'   => CalculadoraPrioridad::DECLARABLES,
            'escala'        => array_keys(CalculadoraPrioridad::ESCALA),
            'escalamientos' => CalculadoraPrioridad::ESCALAMIENTOS,
            'esfuerzos'     => CalculadoraPrioridad::ESFUERZOS,
            'niveles'       => CalculadoraPrioridad::NIVELES,
        ];
    }
}
