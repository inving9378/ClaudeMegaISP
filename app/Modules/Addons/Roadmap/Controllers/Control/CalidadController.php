<?php

namespace App\Modules\Addons\Roadmap\Controllers\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlAssessment;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlEvidence;
use App\Modules\Addons\Roadmap\Services\Control\CertificacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\EvaluacionComponentes;
use App\Modules\Addons\Roadmap\Services\Control\EvidenciaComponentes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * #2202 — evidencias, evaluaciones y certificaciones de un componente. No devuelve niveles M0–M5
 * (sin aprobar) ni una cifra global.
 */
class CalidadController extends ControlController
{
    private const EVALUAR = 'roadmap.control.evaluar';

    private const LISTA_MAX = 100;

    // GET /api/roadmap/control/componentes/{id}/calidad
    public function show(Request $request, int $id, EvaluacionComponentes $evaluaciones): JsonResponse
    {
        $this->exigir('roadmap.control.view');

        $c = DevctlComponent::query()->findOrFail($id);
        $evidencias = $c->evidencias()->orderByDesc('id')->limit(self::LISTA_MAX)->get();
        $certificaciones = $c->certificaciones()->orderByDesc('id')->limit(self::LISTA_MAX)->get();
        $calculo = $evaluaciones->calcular($c, $c->version_actual);

        $ids = $evidencias->pluck('registrada_por_id')->filter()->unique()->values();
        $nombres = $ids->isEmpty() ? collect() : User::query()->whereIn('id', $ids)
            ->get(['id', 'name', 'father_last_name', 'login_user'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->name} {$u->father_last_name}") ?: $u->login_user]);

        return response()->json([
            'ok'             => true,
            'version_actual' => $c->version_actual,
            'evidencias'     => $evidencias->map(fn (DevctlEvidence $e) => [
                'id'             => $e->id,
                'tipo'           => $e->tipo,
                'fecha'          => $e->fecha->toDateString(),
                'origen'         => $e->origen,
                'alcance'        => $e->alcance,
                'referencia'     => $e->referencia,
                'version'        => $e->version,
                'commit'         => $e->commit,
                'vigente_hasta'  => $e->vigente_hasta->toDateString(),
                'vigencia'       => $e->vigencia($c->version_actual),
                'registrada_por' => $nombres[$e->registrada_por_id] ?? null,
            ])->all(),
            // null = no hay metodología activa.
            'calculo'        => $calculo === null ? null : [
                'metodologia_version' => $calculo['metodologia_version'],
                'cobertura'           => $calculo['cobertura'],
                'confianza'           => $calculo['confianza'],
                'bloqueos'            => $calculo['bloqueos'],
                'criterios'           => array_map(fn ($d) => [
                    'clave'         => $d['clave'],
                    'nombre'        => $d['nombre'],
                    'bloqueante'    => $d['bloqueante'],
                    'resultado'     => $d['resultado'],
                    'justificacion' => $d['justificacion'],
                    'motivo'        => $d['motivo'],
                    'evidencia'     => $d['calificado'] ? $d['evidencia'] : null,
                    'fecha'         => $d['fecha'],
                ], $calculo['detalle']),
            ],
            'certificaciones' => $certificaciones->map(fn ($x) => [
                'id'                   => $x->id,
                'version'              => $x->version,
                'commit'               => $x->commit,
                'estado'               => $x->estado,
                'nota'                 => $x->nota,
                'certificada_por'      => $x->certificada_por_login,
                'certificada_at'       => $x->certificada_at->toIso8601String(),
                'revalidacion_motivo'  => $x->revalidacion_motivo,
                'revalidacion_detalle' => $x->revalidacion_detalle,
                'revalidacion_at'      => $x->revalidacion_at?->toIso8601String(),
            ])->all(),
            'catalogos' => [
                'tipos_evidencia' => DevctlEvidence::TIPOS,
                'resultados'      => DevctlAssessment::RESULTADOS,
                'motivos'         => CertificacionComponentes::MOTIVOS,
            ],
            'puede' => [
                'evaluar'    => $request->user()->can(self::EVALUAR),
                'certificar' => $request->user()->can(CertificacionComponentes::PERMISO),
            ],
        ]);
    }

    // POST /api/roadmap/control/evaluaciones/componentes/{id}/evidencias
    public function evidencia(Request $request, int $id, EvidenciaComponentes $evidencias): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $e = $evidencias->registrar(
            DevctlComponent::query()->findOrFail($id),
            $request->only(['tipo', 'fecha', 'origen', 'alcance', 'referencia', 'version', 'commit', 'vigente_hasta']),
            $request->user()
        );

        return response()->json(['ok' => true, 'id' => $e->id], 201);
    }

    // POST /api/roadmap/control/evaluaciones/componentes/{id}/criterios
    public function evaluar(Request $request, int $id, EvaluacionComponentes $evaluaciones): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'criterio'      => ['required', 'string', 'max:80'],
            'resultado'     => ['required', Rule::in(DevctlAssessment::RESULTADOS)],
            'justificacion' => ['nullable', 'string', 'max:2000'],
            'evidencias'    => ['nullable', 'array', 'max:20'],
            'evidencias.*'  => ['integer'],
        ]);
        $e = $evaluaciones->registrar(
            DevctlComponent::query()->findOrFail($id), $d['criterio'], $d['resultado'],
            $d['justificacion'] ?? null, $request->user(), $d['evidencias'] ?? []
        );

        return response()->json(['ok' => true, 'id' => $e->id], 201);
    }

    // POST /api/roadmap/control/evaluaciones/componentes/{id}/revalidacion
    public function revalidacion(Request $request, int $id, CertificacionComponentes $certificaciones): JsonResponse
    {
        $this->exigir(self::EVALUAR);

        $d = $request->validate([
            'motivo'        => ['required', Rule::in(CertificacionComponentes::MOTIVOS)],
            'detalle'       => ['required', 'string', 'min:3', 'max:2000'],
            'version_nueva' => ['nullable', 'string', 'max:60'],
        ]);
        $n = $certificaciones->pedirRevalidacion(
            DevctlComponent::query()->findOrFail($id), $d['motivo'], $d['detalle'],
            $d['version_nueva'] ?? null, $request->user()->id
        );

        return response()->json(['ok' => true, 'pendientes' => $n]);
    }

    // POST /api/roadmap/control/certificaciones/componentes/{id}
    public function certificar(Request $request, int $id, CertificacionComponentes $certificaciones): JsonResponse
    {
        $this->exigir(CertificacionComponentes::PERMISO);

        $d = $request->validate([
            'version'  => ['required', 'string', 'max:60'],
            'commit'   => ['nullable', 'string', 'regex:/^[0-9a-f]{7,40}$/i'],
            'nota'     => ['required', 'string', 'min:3', 'max:2000'],
            'confirmo' => ['accepted'],
        ]);
        $cert = $certificaciones->certificar(
            DevctlComponent::query()->findOrFail($id), $d['version'], $d['commit'] ?? null, $d['nota']
        );

        return response()->json(['ok' => true, 'id' => $cert->id], 201);
    }
}
