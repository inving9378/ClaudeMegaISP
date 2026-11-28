<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Modules\Addons\Roadmap\Models\DevctlComponent;
use App\Modules\Addons\Roadmap\Models\DevctlDebt;
use App\Modules\Addons\Roadmap\Models\DevctlFinding;
use App\Modules\Addons\Roadmap\Models\DevctlFreeze;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * #2207 — control de crecimiento, en solo lectura. Cuenta lo que hay en roadmap_items; lo que no se
 * puede saber se informa aparte (sin fecha de cierre, componentes sin tareas ligadas), nunca como cero.
 */
class CrecimientoDesarrollo
{
    private const CERRADOS = ['completado', 'cancelado', 'rechazado'];

    private const LISTA_MAX = 50;

    public function informe(int $dias): array
    {
        $desde = now()->subDays($dias)->startOfDay();

        return [
            'periodo'     => ['dias' => $dias, 'desde' => $desde->toDateString()],
            'tareas'      => $this->tareas($desde),
            'componentes' => $this->actividad($desde),
            'controles'   => $this->controles(),
            'propuestas'  => $this->propuestas(),
        ];
    }

    private function tareas($desde): array
    {
        $t = DB::table('roadmap_items')->selectRaw(
            'sum(created_at >= ?) as nuevas,
             sum(estado_aprobacion = ? and completed_at >= ?) as terminadas,
             sum(estado_aprobacion = ? and completed_at is null) as terminadas_sin_fecha',
            [$desde, 'completado', $desde, 'completado']
        )->first();

        $edad = 'datediff(?, created_at)';
        $hoy = now()->toDateString();
        $a = $this->abiertas(DB::table('roadmap_items'))->selectRaw(
            "count(*) as total,
             sum(estado_aprobacion = 'en_progreso') as en_curso,
             sum($edad <= 7) as d7,
             sum($edad between 8 and 30) as d30,
             sum($edad between 31 and 90) as d90,
             sum($edad > 90) as mas90,
             sum(created_at is null) as sin_fecha",
            [$hoy, $hoy, $hoy, $hoy]
        )->first();

        return [
            'nuevas'               => (int) $t->nuevas,
            'terminadas'           => (int) $t->terminadas,
            'terminadas_sin_fecha' => (int) $t->terminadas_sin_fecha,
            'abiertas'             => (int) $a->total,
            'en_curso'             => (int) $a->en_curso,
            'antiguedad'           => [
                'hasta_7' => (int) $a->d7, 'de_8_a_30' => (int) $a->d30, 'de_31_a_90' => (int) $a->d90,
                'mas_de_90' => (int) $a->mas90, 'sin_fecha' => (int) $a->sin_fecha,
            ],
        ];
    }

    private function abiertas(Builder $q, string $t = 'roadmap_items'): Builder
    {
        return $q->whereNotIn("$t.estado_aprobacion", self::CERRADOS)
            ->where(fn ($w) => $w->whereNull("$t.status")->orWhereNotIn("$t.status", ['done', 'cancelled']))
            ->whereNull("$t.archivado_at");
    }

    /** Tareas ligadas a cada componente: vínculos confirmados y las de sus hallazgos y deuda. */
    private function vinculos(): Builder
    {
        $q = DB::table('devctl_component_items')->where('estado', 'confirmado')->select('component_id', 'roadmap_item_id');
        foreach (['devctl_findings', 'devctl_debts'] as $tabla) {
            $q->union(DB::table($tabla)->whereNotNull('roadmap_item_id')->select('component_id', 'roadmap_item_id'));
        }

        return $q;
    }

    /** Actividad = una tarea ligada creada o terminada en el periodo, o en curso. */
    private function actividad($desde): array
    {
        $filas = DB::table('devctl_components as c')
            ->leftJoinSub($this->vinculos(), 'v', 'v.component_id', '=', 'c.id')
            ->leftJoin('roadmap_items as i', 'i.id', '=', 'v.roadmap_item_id')
            ->whereIn('c.clasificacion', ['candidato', 'confirmado'])
            ->whereNull('c.desaparecido_at')
            ->groupBy('c.id', 'c.nombre', 'c.clasificacion')
            ->orderBy('c.nombre')
            ->selectRaw(
                "c.id, c.nombre, c.clasificacion, count(i.id) as tareas,
                 sum(i.estado_aprobacion = 'en_progreso') as en_curso,
                 sum(i.created_at >= ? or i.completed_at >= ? or i.estado_aprobacion = 'en_progreso') as recientes,
                 max(greatest(coalesce(i.completed_at, i.created_at), i.created_at)) as ultima",
                [$desde, $desde]
            )->get();

        $quietos = $filas->filter(fn ($f) => $f->tareas > 0 && ! $f->recientes)->values();

        return [
            'total'            => $filas->count(),
            'con_actividad'    => $filas->filter(fn ($f) => $f->recientes > 0)->count(),
            'sin_actividad'    => $quietos->count(),
            // Sin tareas ligadas no se sabe si hay actividad.
            'sin_informacion'  => $filas->filter(fn ($f) => (int) $f->tareas === 0)->count(),
            'lista_sin_actividad' => $quietos->take(self::LISTA_MAX)->map(fn ($f) => [
                'id' => (int) $f->id, 'nombre' => $f->nombre, 'tareas' => (int) $f->tareas, 'ultima' => $f->ultima,
            ])->all(),
        ];
    }

    /** Congelamientos y límites activos con lo que hoy los incumple (descontando excepciones). */
    private function controles(): array
    {
        $activos = DevctlFreeze::query()->activos()->with('componente:id,nombre')->orderByDesc('id')->get();
        $excepciones = $activos->where('clase', 'excepcion')->groupBy('freeze_id');
        $areas = CongelamientoAreas::areas();

        return $activos->where('clase', '!=', 'excepcion')->values()->map(function (DevctlFreeze $f) use ($excepciones, $areas) {
            $propias = $excepciones->get($f->id, collect());
            $consulta = $this->abiertas(DB::table('roadmap_items as i'), 'i')
                ->whereNotIn('i.id', $propias->pluck('roadmap_item_id')->all());
            $f->area !== null
                ? $consulta->where('i.modulo_slug', $f->area)
                : $consulta->whereIn('i.id', DB::query()->fromSub($this->vinculos(), 'v')
                    ->where('v.component_id', $f->component_id)->select('v.roadmap_item_id'));

            // Congelamiento: lo que está en curso o nació después de congelar. Límite: lo en curso.
            $consulta->where(function ($w) use ($f) {
                $w->where('i.estado_aprobacion', 'en_progreso');
                if ($f->clase === 'congelamiento') {
                    $w->orWhere('i.created_at', '>=', $f->created_at);
                }
            });
            $total = (clone $consulta)->count();
            $incumple = $f->clase === 'limite' ? $total > $f->limite_en_curso : $total > 0;

            return [
                'id'              => $f->id,
                'clase'           => $f->clase,
                'alcance'         => $f->area !== null ? ($areas[$f->area] ?? $f->area) : $f->componente?->nombre,
                'component_id'    => $f->component_id,
                'area'            => $f->area,
                'limite_en_curso' => $f->limite_en_curso,
                'motivo'          => $f->motivo,
                'hasta'           => $f->hasta?->toDateString(),
                'aprobado_por'    => $f->aprobada_por_login,
                'desde'           => $f->created_at?->toDateString(),
                'afectadas'       => $total,
                'aviso'           => $incumple,
                'tareas'          => $incumple ? $consulta->orderByDesc('i.id')->limit(self::LISTA_MAX)
                    ->get(['i.id', 'i.title', 'i.estado_aprobacion'])->all() : [],
                'excepciones'     => $propias->map(fn ($e) => [
                    'id' => $e->id, 'item_id' => $e->roadmap_item_id, 'motivo' => $e->motivo,
                    'hasta' => $e->hasta?->toDateString(), 'aprobado_por' => $e->aprobada_por_login,
                ])->values()->all(),
            ];
        })->all();
    }

    private function propuestas(): array
    {
        $lista = collect([DevctlFinding::class, DevctlDebt::class])->flatMap(
            fn ($modelo) => $modelo::query()->where('estado', 'abierto')->whereNotNull('propuesta_at')
                ->with('componente:id,nombre')->orderBy('propuesta_at')->limit(self::LISTA_MAX)->get()
        )->sortBy('propuesta_at')->values();

        $abiertos = fn (string $modelo) => $modelo::query()->where('estado', 'abierto')->count();

        return [
            'hallazgos_abiertos' => $abiertos(DevctlFinding::class),
            'deudas_abiertas'    => $abiertos(DevctlDebt::class),
            'pendientes'         => $lista->take(self::LISTA_MAX)->map(fn ($r) => [
                'clase' => $r->clase(), 'id' => $r->id, 'titulo' => $r->titulo, 'component_id' => $r->component_id,
                'componente' => $r->componente?->nombre, 'accion' => $r->propuesta_accion,
                'item_id' => $r->propuesta_item_id, 'fecha' => $r->propuesta_at->toIso8601String(),
            ])->all(),
        ];
    }

    /** Opciones para registrar un congelamiento o límite. */
    public function alcances(): array
    {
        return [
            'componentes' => DevctlComponent::query()->whereIn('clasificacion', ['candidato', 'confirmado'])
                ->orderBy('nombre')->get(['id', 'nombre']),
            'areas' => CongelamientoAreas::areas(),
        ];
    }
}
