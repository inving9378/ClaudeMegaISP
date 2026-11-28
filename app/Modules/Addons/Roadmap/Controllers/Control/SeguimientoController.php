<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlDebt;
use App\Modules\Addons\Roadmap\Models\DevctlFinding;
use App\Modules\Addons\Roadmap\Models\DevctlTracked;
use App\Modules\Addons\Roadmap\Services\Control\SeguimientoComponentes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * #2207 — hallazgos y deuda técnica. Registrar, proponer, bloquear y resolver piden «evaluar»;
 * aprobar o rechazar la propuesta y descartar piden «priorizar».
 */
class SeguimientoController extends ControlController
{
    private const EVALUAR = 'roadmap.control.evaluar';

    private const PRIORIZAR = 'roadmap.control.priorizar';

    private const LISTA_MAX = 100;

    public function __construct(private SeguimientoComponentes $seguimiento)
    {
    }

    // GET /api/roadmap/control/componentes/{id}/seguimiento
    public function show(Request $request, int $id): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $c = DevctlComponent::query()->findOrFail($id, ['id']);
        $listas = [];
        foreach (['hallazgos' => DevctlFinding::class, 'deudas' => DevctlDebt::class] as $nombre => $modelo) {
            // Abiertos primero; el total permite avisar si la lista se cortó.
            $listas[$nombre] = $modelo::query()->where('component_id', $c->id)
                ->orderByRaw("estado = 'abierto' desc")->orderByDesc('id')->limit(self::LISTA_MAX)->get();
        }
        $todos = $listas['hallazgos']->concat($listas['deudas']);

        $ids = $todos->pluck('roadmap_item_id')->concat($todos->pluck('propuesta_item_id'))->filter()->unique()->values();
        $items = $ids->isEmpty() ? collect() : DB::table('roadmap_items')->whereIn('id', $ids->all())
            ->get(['id', 'title', 'estado_aprobacion'])->keyBy('id');
        $userIds = $todos->pluck('registrado_por_id')->filter()->unique()->values();
        $nombres = $userIds->isEmpty() ? collect() : User::query()->whereIn('id', $userIds)
            ->get(['id', 'name', 'father_last_name', 'login_user'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->name} {$u->father_last_name}") ?: $u->login_user]);

        $fila = fn (DevctlTracked $r) => [
            'id'             => $r->id,
            'finding_id'     => $r->finding_id,
            'titulo'         => $r->titulo,
            'detalle'        => $r->detalle,
            'severidad'      => $r->severidad,
            'estado'         => $r->estado,
            'bloqueo'        => $r->bloqueo,
            'bloqueo_motivo' => $r->bloqueo_motivo,
            'propuesta'      => $r->propuesta_at === null ? null : [
                'accion' => $r->propuesta_accion, 'titulo' => $r->propuesta_titulo,
                'nivel'  => $r->propuesta_nivel, 'item_id' => $r->propuesta_item_id,
                'fecha'  => $r->propuesta_at->toIso8601String(),
            ],
            'tarea'          => $r->roadmap_item_id ? ($items[$r->roadmap_item_id] ?? ['id' => $r->roadmap_item_id]) : null,
            'tarea_origen'   => $r->tarea_origen,
            'resolucion'     => $r->resolucion,
            'evidencia_id'   => $r->evidence_id,
            'registrado_por' => $nombres[$r->registrado_por_id] ?? null,
            'fecha'          => $r->created_at?->toIso8601String(),
        ];

        return response()->json([
            'ok'        => true,
            'hallazgos' => $listas['hallazgos']->map($fila)->all(),
            'deudas'    => $listas['deudas']->map($fila)->all(),
            'totales'   => [
                'hallazgos' => DevctlFinding::query()->where('component_id', $c->id)->count(),
                'deudas'    => DevctlDebt::query()->where('component_id', $c->id)->count(),
            ],
            'catalogos' => [
                'severidades' => DevctlTracked::SEVERIDADES,
                'solicitudes' => SeguimientoComponentes::SOLICITUDES,
            ],
            'puede'     => [
                'evaluar'   => $request->user()->can(self::EVALUAR),
                'priorizar' => $request->user()->can(self::PRIORIZAR),
            ],
        ]);
    }

    // POST /api/roadmap/control/evaluaciones/componentes/{id}/{hallazgos|deudas}
    public function registrar(Request $request, int $id, string $tipo): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'titulo'     => ['required', 'string', 'min:5', 'max:190'],
            'detalle'    => ['required', 'string', 'min:3', 'max:4000'],
            'severidad'  => ['nullable', Rule::in(DevctlTracked::SEVERIDADES)],
            'finding_id' => ['nullable', 'integer'],
        ]);
        [$r, $nuevo] = $this->seguimiento->registrar(
            $tipo === 'deudas' ? 'deuda' : 'hallazgo',
            DevctlComponent::query()->findOrFail($id), $d['titulo'], $d['detalle'],
            $d['severidad'] ?? 'sin_informacion', $request->user()->id, $d['finding_id'] ?? null
        );

        return response()->json(['ok' => true, 'id' => $r->id, 'nuevo' => $nuevo], $nuevo ? 201 : 200);
    }

    // POST /api/roadmap/control/evaluaciones/{tipo}/{id}/propuesta
    public function proponer(Request $request, string $tipo, int $id): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'accion'  => ['required', Rule::in(['crear', 'vincular'])],
            'titulo'  => ['nullable', 'string', 'min:5', 'max:190'],
            // Nunca nivel A: una tarea salida de un hallazgo no entra por la vía automática.
            'nivel'   => ['nullable', Rule::in(['B', 'C'])],
            'item_id' => ['required_if:accion,vincular', 'nullable', 'integer', 'min:1'],
        ]);
        $this->seguimiento->proponer($this->registro($tipo, $id), $d['accion'], $d, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    // POST /api/roadmap/control/evaluaciones/{tipo}/{id}/bloqueo
    public function bloqueo(Request $request, string $tipo, int $id): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'bloqueo' => ['required', 'boolean'],
            'motivo'  => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $this->seguimiento->bloquear($this->registro($tipo, $id), (bool) $d['bloqueo'], $d['motivo'], $request->user()->id);

        return response()->json(['ok' => true]);
    }

    // POST /api/roadmap/control/evaluaciones/{tipo}/{id}/resolucion
    public function resolver(Request $request, string $tipo, int $id): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'evidencia_id' => ['required', 'integer'],
            'nota'         => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $this->seguimiento->resolver($this->registro($tipo, $id), $d['evidencia_id'], $d['nota'], $request->user()->id);

        return response()->json(['ok' => true]);
    }

    // POST /api/roadmap/control/evaluaciones/componentes/{id}/solicitud
    public function solicitar(Request $request, int $id): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'tipo'   => ['required', Rule::in(SeguimientoComponentes::SOLICITUDES)],
            'motivo' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $this->seguimiento->solicitar(
            DevctlComponent::query()->findOrFail($id), $d['tipo'], $d['motivo'], $request->user()->id
        );

        return response()->json(['ok' => true], 201);
    }

    // POST /api/roadmap/control/priorizacion/{tipo}/{id}/aprobacion
    public function aprobar(Request $request, string $tipo, int $id): JsonResponse
    {
        $this->exigir(self::PRIORIZAR);
        $this->exigirPersona($request);

        $request->validate(['confirmo' => ['accepted']]);

        return response()->json(['ok' => true] + $this->seguimiento->aprobar($this->registro($tipo, $id), $request->user()));
    }

    // POST /api/roadmap/control/priorizacion/{tipo}/{id}/rechazo
    public function rechazar(Request $request, string $tipo, int $id): JsonResponse
    {
        $this->exigir(self::PRIORIZAR);

        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:2000']]);
        $this->seguimiento->rechazarPropuesta($this->registro($tipo, $id), $d['motivo'], $request->user()->id);

        return response()->json(['ok' => true]);
    }

    // POST /api/roadmap/control/priorizacion/{tipo}/{id}/descarte
    public function descartar(Request $request, string $tipo, int $id): JsonResponse
    {
        $this->exigir(self::PRIORIZAR);

        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:2000']]);
        $this->seguimiento->descartar($this->registro($tipo, $id), $d['motivo'], $request->user()->id);

        return response()->json(['ok' => true]);
    }

    private function registro(string $tipo, int $id): DevctlTracked
    {
        return ($tipo === 'deudas' ? DevctlDebt::class : DevctlFinding::class)::query()->findOrFail($id);
    }
}
