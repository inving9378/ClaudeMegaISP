<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Models\User;
use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlComponentHistory;
use App\Modules\Addons\Roadmap\Models\DevctlFreeze;
use App\Modules\Addons\Roadmap\Models\DevctlPlanStage;
use App\Modules\Addons\Roadmap\Models\DevctlPriorityScore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * #2206 — plan maestro por áreas reconciliado con el inventario, orden de «qué terminar primero» y
 * siguiente mejor acción. Congelar un área es un aviso: no frena el despacho. Nada aquí ejecuta nada.
 */
class PlanMaestro
{
    private const HISTORIAL_MAX = 20;

    public function __construct(
        private PrioridadComponentes $prioridades,
        private SiguienteAccion $siguiente,
        private FiltroTextoSensible $filtro
    ) {
    }

    /** Número fijo de consultas, sin importar cuántos componentes haya. */
    public function panorama(): array
    {
        $config = $this->prioridades->configuracion();
        $etapas = DevctlPlanStage::query()->orderBy('orden')->orderBy('id')->get();
        $componentes = $this->prioridades->consultaActivos()->orderBy('nombre')->orderBy('id')
            ->get(['id', 'clave', 'nombre', 'clasificacion', 'criticidad', 'plan_stage_id']);
        $ids = $componentes->pluck('id')->all();

        $aristas = $this->prioridades->aristas($ids);
        $desbloqueos = $this->siguiente->desbloqueos($aristas);
        $situaciones = $this->siguiente->situaciones($aristas);

        $ultimas = DevctlPriorityScore::query()->whereIn(
            'id', DB::table('devctl_priority_scores')->selectRaw('max(id)')->groupBy('component_id')
        )->get()->keyBy('component_id');
        // Solo columnas ligeras de roadmap_items: el log de un item pesa cientos de KB.
        $abiertos = DB::table('devctl_component_items as v')
            ->join('roadmap_items as i', 'i.id', '=', 'v.roadmap_item_id')
            ->where('v.estado', 'confirmado')
            ->whereNotIn('i.status', ['done', 'cancelled'])
            ->whereNotIn('i.estado_aprobacion', ['completado', 'cancelado', 'rechazado'])
            ->orderBy('i.id')->get(['v.component_id', 'i.id'])->groupBy('component_id');
        $evaluados = DB::table('devctl_assessments')->where('resultado', '!=', 'no_evaluado')
            ->distinct()->pluck('component_id')->flip();
        $certificados = DB::table('devctl_certifications')->where('estado', 'vigente')
            ->distinct()->pluck('component_id')->flip();

        // #2207 — congelamientos por componente (los de área transversal no se cruzan: el inventario no guarda área).
        $congelados = DevctlFreeze::query()->activos()->where('clase', 'congelamiento')
            ->whereNotNull('component_id')->pluck('component_id')->flip();

        $porEtapa = $etapas->keyBy('id');
        $idEtapa = $etapas->pluck('id', 'clave');

        $filas = $componentes->map(function (DevctlComponent $c) use (
            $config, $ultimas, $desbloqueos, $situaciones, $abiertos, $evaluados, $certificados, $congelados, $porEtapa, $idEtapa
        ) {
            $score = $ultimas->get($c->id);
            $r = $this->prioridades->calcular(
                $c, $config, $this->prioridades->declarado($score), $desbloqueos[$c->id] ?? null
            );
            $etapa = $porEtapa->get($c->plan_stage_id);

            return [
                'id'             => $c->id,
                'clave'          => $c->clave,
                'nombre'         => $c->nombre,
                'clasificacion'  => $c->clasificacion,
                'nivel'          => $r['nivel'],
                'origen_nivel'   => $r['origen_nivel'],
                'puntaje'        => $r['puntaje'],
                'puntaje_maximo' => $r['puntaje_maximo'],
                'provisional'    => $r['provisional'],
                'sin_dato'       => $r['sin_dato'],
                'esfuerzo'       => $r['esfuerzo'],
                'calificado'     => $score !== null,
                'desbloquea'     => $desbloqueos[$c->id] ?? null,
                // sin_dependencias = nada confirmado lo menciona; no significa que esté libre.
                'situacion'      => $situaciones[$c->id] ?? 'sin_dependencias',
                'etapa_id'       => $etapa?->id,
                'etapa_sugerida_id' => $etapa ? null : ($idEtapa[PlanInicial::sugerida($c->clave)] ?? null),
                'orden_etapa'    => $etapa?->orden,
                'congelada'      => (bool) $etapa?->congelada || isset($congelados[$c->id]),
                'escalado'       => $r['escalamientos'] !== [],
                'items_abiertos' => $abiertos->get($c->id)?->pluck('id')->map(fn ($i) => (int) $i)->all() ?? [],
                'evaluado'       => isset($evaluados[$c->id]),
                'certificado'    => isset($certificados[$c->id]),
            ];
        })->all();

        $ordenadas = $this->siguiente->ordenar($filas);
        $autores = $this->nombres($etapas->flatMap(fn ($e) => array_column($e->historial ?? [], 'user_id'))->all());
        $inventario = $componentes->pluck('clave')->flip();
        $deEtapas = collect($ordenadas)->groupBy('etapa_id');

        return [
            'config'      => $config->only(
                ['version', 'pesos', 'umbrales', 'escalamientos', 'tope_desbloqueos', 'notas']
            ),
            'etapas'      => $etapas->map(function (DevctlPlanStage $e) use ($deEtapas, $autores, $inventario) {
                $suyos = $deEtapas->get($e->id, collect());
                $niveles = array_fill_keys(CalculadoraPrioridad::NIVELES, 0);
                foreach ($suyos as $c) {
                    if ($c['nivel'] !== null) {
                        $niveles[$c['nivel']]++;
                    }
                }

                return [
                    'id'                    => $e->id,
                    'clave'                 => $e->clave,
                    'nombre'                => $e->nombre,
                    'orden'                 => $e->orden,
                    'condiciones_avance'    => $e->condiciones_avance,
                    'congelada'             => $e->congelada,
                    'motivo_congelamiento'  => $e->motivo_congelamiento,
                    'componentes'           => $suyos->count(),
                    'por_nivel'             => $niveles,
                    'sin_prioridad'         => $suyos->whereNull('nivel')->count(),
                    // Claves que el plan nombra y el inventario activo no tiene.
                    'fuera_del_inventario'  => array_values(array_filter(
                        PlanInicial::ETAPAS[$e->clave]['componentes'] ?? [], fn ($k) => ! isset($inventario[$k])
                    )),
                    'historial'             => array_map(fn ($h) => [
                        'fecha' => $h['ts'], 'usuario' => $autores[$h['user_id']] ?? null,
                        'cambios' => $h['cambios'], 'motivo' => $h['motivo'],
                    ], array_slice(array_reverse($e->historial ?? []), 0, self::HISTORIAL_MAX)),
                ];
            })->all(),
            'componentes' => $ordenadas,
            'siguiente'   => $this->siguiente->elegir($filas, $aristas),
        ];
    }

    /** Confirma (o quita) el área de un componente. */
    public function asignarEtapa(DevctlComponent $componente, array $datos, int $userId): bool
    {
        $d = Validator::make($datos, [
            'etapa_id' => ['present', 'nullable', 'integer', 'exists:devctl_plan_stages,id'],
        ])->validate();
        $nueva = $d['etapa_id'] === null ? null : (int) $d['etapa_id'];

        return DB::transaction(function () use ($componente, $nueva, $userId) {
            $c = DevctlComponent::query()->lockForUpdate()->findOrFail($componente->id);
            $antes = $c->plan_stage_id === null ? null : (int) $c->plan_stage_id;
            if ($antes === $nueva) {
                return false;
            }
            $nombres = DevctlPlanStage::query()->whereIn('id', array_filter([$antes, $nueva]))->pluck('nombre', 'id');
            $c->plan_stage_id = $nueva;
            $c->save();
            DevctlComponentHistory::create([
                'component_id' => $c->id,
                'evento'       => 'etapa',
                'cambios'      => ['etapa' => [$nombres[$antes] ?? null, $nombres[$nueva] ?? null]],
                'origen'       => 'persona',
                'user_id'      => $userId,
            ]);

            return true;
        });
    }

    /** Orden, condiciones de avance y congelamiento de un área, con motivo. */
    public function actualizarEtapa(DevctlPlanStage $etapa, array $datos, int $userId): bool
    {
        $d = Validator::make($datos, [
            'orden'                => ['sometimes', 'required', 'integer', 'between:1,999'],
            'condiciones_avance'   => ['sometimes', 'nullable', 'string', 'max:2000'],
            'congelada'            => ['sometimes', 'required', 'boolean'],
            'motivo_congelamiento' => ['nullable', 'required_if:congelada,true,1', 'string', 'min:3', 'max:1000'],
            'motivo'               => ['required', 'string', 'min:3', 'max:500'],
        ])->validate();
        $this->filtro->exigirLimpio([
            'condiciones_avance'   => $d['condiciones_avance'] ?? null,
            'motivo_congelamiento' => $d['motivo_congelamiento'] ?? null,
            'motivo'               => $d['motivo'],
        ]);

        return DB::transaction(function () use ($etapa, $d, $userId) {
            $e = DevctlPlanStage::query()->lockForUpdate()->findOrFail($etapa->id);
            $nuevo = array_intersect_key($d, array_flip(['orden', 'condiciones_avance', 'congelada']));
            if (isset($nuevo['orden'])) {
                $nuevo['orden'] = (int) $nuevo['orden'];
            }
            if (array_key_exists('congelada', $nuevo)) {
                $nuevo['congelada'] = filter_var($nuevo['congelada'], FILTER_VALIDATE_BOOLEAN);
            }
            if ($nuevo['congelada'] ?? $e->congelada) {
                if (isset($d['motivo_congelamiento'])) {
                    $nuevo['motivo_congelamiento'] = $d['motivo_congelamiento'];
                }
            } else {
                $nuevo['motivo_congelamiento'] = null;
            }

            $cambios = [];
            foreach ($nuevo as $campo => $valor) {
                if ($e->{$campo} !== $valor) {
                    $cambios[$campo] = [$e->{$campo}, $valor];
                    $e->{$campo} = $valor;
                }
            }
            if ($cambios === []) {
                return false;
            }
            $e->historial = array_merge($e->historial ?? [], [[
                'ts' => now()->toIso8601String(), 'user_id' => $userId, 'cambios' => $cambios, 'motivo' => $d['motivo'],
            ]]);
            $e->actualizada_por_id = $userId;
            $e->save();

            return true;
        });
    }

    /** @return array<int, string> */
    public function nombres(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : User::query()->whereIn('id', $ids)
            ->get(['id', 'name', 'father_last_name', 'login_user'])
            ->mapWithKeys(fn ($u) => [$u->id => trim("{$u->name} {$u->father_last_name}") ?: $u->login_user])->all();
    }
}
