<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoOrdenTiempo;
use App\Modules\Addons\Talento\Models\TalentoTrayecto;
use App\Modules\Addons\Talento\Support\PlantaExterna;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2-dic-2026 (jefe de planta externa): «medir los tiempos de trayecto de un punto a otro» y, al final del día, cuánto
 * fue de órdenes, cuánto de trayectos y cuánto quedó sin justificar.
 *
 * El trayecto empieza al tocar «Comenzar trayecto» (al cerrar una orden o desde «Hoy») y termina solo al iniciar (o
 * continuar) la siguiente orden, o al terminar el día. Mientras corre, no corre el reloj de ninguna orden.
 */
class TrayectosService
{
    public static function disponible(): bool
    {
        return Schema::hasTable('talento_trayectos');
    }

    public function iniciar(TalentoColaborador $colaborador, ?int $desdeTareaId = null, ?float $lat = null, ?float $lng = null, ?Carbon $at = null): ?TalentoTrayecto
    {
        if (! self::disponible() || ! $colaborador->user_id) {
            return null;
        }
        $at ??= now();
        $userId = (int) $colaborador->user_id;
        // 24-dic-2026: si ya va en trayecto desde hoy (p. ej. empezó solo al cerrar la orden), sigue el mismo. Así
        // «Comenzar trayecto» de las apps anteriores a la 1.65 no lo vuelve a empezar.
        $abierto = TalentoTrayecto::where('user_id', $userId)->whereNull('fin_at')
            ->where('inicio_at', '>=', $at->copy()->startOfDay())->where('inicio_at', '<=', $at)->latest('inicio_at')->first();
        if ($abierto) {
            // El que empezó solo no trae ubicación; la de la app, si la manda, es de donde sale.
            if ($abierto->inicio_lat === null && $lat !== null && $lng !== null) {
                $abierto->update(['inicio_lat' => $lat, 'inicio_lng' => $lng]);
            }

            return $abierto;
        }
        $this->terminarAbierto($userId, $at, 'manual');
        app(TiemposOrdenService::class)->detenerDe($userId, 'trayecto', $at);
        // Sin decir de qué orden sale, la última que cerró hoy.
        $desdeTareaId ??= Task::where('completed_by', $userId)->where('status', 'Done')
            ->where('finish_at', '>=', $at->copy()->startOfDay())->orderByDesc('finish_at')->value('id');

        return TalentoTrayecto::create([
            'user_id' => $userId, 'colaborador_id' => $colaborador->id, 'desde_tarea_id' => $desdeTareaId,
            'inicio_at' => $at, 'inicio_lat' => $lat, 'inicio_lng' => $lng,
        ]);
    }

    /**
     * 24-dic-2026 (planta externa): «se mide el tiempo de recorrido y al darle iniciar se pausa hasta que terminen la
     * orden y se desplacen a la siguiente». Al cerrar una orden de planta externa empieza solo el trayecto de quienes la
     * trabajaban, a la hora del cierre; termina al iniciar la siguiente, al terminar el día o a mano.
     *
     * No empieza para quien no inició su día, ya está en otra orden o en un trayecto, o ya hizo algo después de esa hora
     * (un cierre que llega tarde por la cola sin señal no le corta lo que ya empezó).
     *
     * @param  int[]  $userIds
     * @return int[] los usuarios a los que les empezó
     */
    public function alCerrarOrden(Task $task, array $userIds, Carbon $at): array
    {
        if (! self::disponible() || ! PlantaExterna::esOrden($task)) {
            return [];
        }
        $empezaron = [];
        foreach (array_unique(array_map('intval', array_filter($userIds))) as $userId) {
            $colaborador = TalentoColaborador::where('user_id', $userId)->where('status', 'active')->first();
            if (! $colaborador || ! $this->diaAbierto($colaborador->id, $at)) {
                continue;
            }
            $ocupado = TalentoOrdenTiempo::where('user_id', $userId)
                ->where(fn ($q) => $q->whereNull('fin_at')->orWhere('inicio_at', '>', $at))->exists()
                || TalentoTrayecto::where('user_id', $userId)
                    ->where(fn ($q) => $q->whereNull('fin_at')->orWhere('inicio_at', '>', $at))->exists();
            if ($ocupado) {
                continue;
            }
            TalentoTrayecto::create([
                'user_id' => $userId, 'colaborador_id' => $colaborador->id, 'desde_tarea_id' => $task->id, 'inicio_at' => $at,
            ]);
            $empezaron[] = $userId;
        }

        return $empezaron;
    }

    /** ¿Inició su día y no lo ha terminado? (la misma regla que arranca el reloj de la cuadrilla) */
    private function diaAbierto(int $colaboradorId, Carbon $at): bool
    {
        return \App\Modules\Addons\Talento\Models\TalentoAttendance::where('colaborador_id', $colaboradorId)
            ->whereIn('status', ['open', 'flagged'])->whereNull('check_out_at')
            ->where('check_in_at', '<=', $at)->where('check_in_at', '>=', $at->copy()->subHours(18))->exists();
    }

    /** Termina el trayecto que esta persona tenga abierto (al iniciar una orden, al terminar el día o a mano). */
    public function terminarAbierto(int $userId, ?Carbon $at = null, string $motivo = 'orden', ?Task $hasta = null, ?float $lat = null, ?float $lng = null): void
    {
        if (! self::disponible()) {
            return;
        }
        $at ??= now();
        if ($hasta && $lat === null && $hasta->geo_data && preg_match('/^\s*(-?[\d.]+)\s*,\s*(-?[\d.]+)/', (string) $hasta->geo_data, $m)) {
            [$lat, $lng] = [(float) $m[1], (float) $m[2]];
        }
        foreach (TalentoTrayecto::where('user_id', $userId)->whereNull('fin_at')->get() as $t) {
            $t->update([
                'fin_at' => $at->greaterThan($t->inicio_at) ? $at : $t->inicio_at, 'fin_motivo' => $motivo,
                'hasta_tarea_id' => $hasta?->id, 'fin_lat' => $lat, 'fin_lng' => $lng,
            ]);
        }
    }

    /** @return array{id:int, inicio_at:string, desde_tarea_id:?int}|null */
    public function actual(int $userId): ?array
    {
        if (! self::disponible()) {
            return null;
        }
        $t = TalentoTrayecto::where('user_id', $userId)->whereNull('fin_at')->latest('inicio_at')->first();

        return $t ? ['id' => $t->id, 'inicio_at' => $t->inicio_at->toIso8601String(), 'desde_tarea_id' => $t->desde_tarea_id] : null;
    }

    /**
     * Resumen del día de cada persona de planta externa (y de quien haya trabajado órdenes o trayectos ese día).
     *
     * @return array<int, array>
     */
    public function productividad(Carbon $dia, ?int $colaboradorId = null): array
    {
        $ini = $dia->copy()->startOfDay();
        $fin = $dia->copy()->endOfDay();
        $hasta = $fin->greaterThan(now()) ? now() : $fin;

        $ids = $colaboradorId ? [$colaboradorId] : PlantaExterna::colaboradorIds();
        if (! $colaboradorId) {
            $conActividad = collect();
            if (TiemposOrdenService::disponible()) {
                $conActividad = $conActividad->merge(TalentoOrdenTiempo::where('inicio_at', '<=', $fin)
                    ->where(fn ($q) => $q->whereNull('fin_at')->orWhere('fin_at', '>=', $ini))->pluck('user_id'));
            }
            if (self::disponible()) {
                $conActividad = $conActividad->merge(TalentoTrayecto::whereBetween('inicio_at', [$ini, $fin])->pluck('user_id'));
            }
            $ids = array_values(array_unique(array_merge($ids,
                TalentoColaborador::whereIn('user_id', $conActividad->unique())->pluck('id')->map(fn ($v) => (int) $v)->all())));
        }

        return TalentoColaborador::whereIn('id', $ids)->whereNotNull('user_id')->with('user')->get()
            ->map(fn (TalentoColaborador $c) => $this->delDia($c, $ini, $fin, $hasta))
            ->filter(fn ($r) => $r['jornada_min'] > 0 || $r['ordenes_min'] > 0 || $r['trayectos_min'] > 0)
            ->sortBy('nombre')->values()->all();
    }

    /**
     * 7-dic-2026 (jefe de planta externa): la suma de varios días por persona («al fin de semana ver cuánto fue el tiempo
     * productivo y cuánto el de traslados»). Mide tres cosas, sin calcular ningún bono:
     * - productividad: horas en órdenes contra horas de traslado (y lo demás de la jornada);
     * - eficiencia: de las órdenes que cerró, el tiempo estimado contra el real, sin las de reloj dudoso (se cuentan
     *   aparte, como en «Puntos»);
     * - calidad: el promedio de las estrellas que le puso el jefe al validar sus órdenes en esos días.
     *
     * @return array<int, array>
     */
    public function rango(Carbon $desde, Carbon $hasta, ?int $colaboradorId = null): array
    {
        $desde = $desde->copy()->startOfDay();
        $hasta = $hasta->copy()->endOfDay();
        $dias = [];
        for ($d = $desde->copy(); $d->lte($hasta) && $d->lte(now()); $d->addDay()) {
            $dias[$d->toDateString()] = collect($this->productividad($d->copy(), $colaboradorId))->keyBy('colaborador_id');
        }
        $ids = collect($dias)->flatMap(fn (Collection $p) => $p->keys())->unique()->values();
        $calidad = $this->calidad($ids->all(), $desde, $hasta);

        return $ids->map(function (int $id) use ($dias, $calidad) {
            $suyos = collect($dias)->map(fn (Collection $p) => $p->get($id))->filter();
            $cerradas = $suyos->flatMap(fn ($d) => $d['ordenes'])->unique('id')
                ->filter(fn ($o) => $o['estado'] === 'Done' && $o['estimado_min'] !== null && $o['real_min'] !== null);
            // 23-dic-2026: la misma regla que «Puntos». Si el reloj se inició al final (real menor a la cuarta parte de
            // lo estimado), la orden no entra a la eficiencia: una de 8 h con 2 min reales la inflaba. Se cuenta aparte.
            $dudosa = fn ($o) => PuntosHorasService::relojDudoso((int) $o['estimado_min'], (int) $o['real_min']);
            $dudosas = $cerradas->filter($dudosa);
            $cerradas = $cerradas->reject($dudosa);

            return [
                'colaborador_id' => $id,
                'nombre'         => $suyos->first()['nombre'],
                'dias'           => $suyos->map(fn ($d, $fecha) => [
                    'fecha'         => $fecha,
                    'jornada_min'   => $d['jornada_min'],
                    'ordenes_min'   => $d['ordenes_min'],
                    'trayectos_min' => $d['trayectos_min'],
                    'otros_min'     => $d['otros_min'],
                    'ordenes'       => count($d['ordenes']),
                ])->values()->all(),
                'jornada_min'    => $suyos->sum('jornada_min'),
                'ordenes_min'    => $suyos->sum('ordenes_min'),
                'trayectos_min'  => $suyos->sum('trayectos_min'),
                'otros_min'      => $suyos->sum('otros_min'),
                'eficiencia'     => [
                    'ordenes'      => $cerradas->count(),
                    'estimado_min' => (int) $cerradas->sum('estimado_min'),
                    'real_min'     => (int) $cerradas->sum('real_min'),
                    'reloj_dudoso' => $dudosas->count(),
                ],
                'calidad'        => $calidad[$id] ?? ['promedio' => null, 'calificadas' => 0],
            ];
        })->sortBy('nombre')->values()->all();
    }

    /** @return array<int, array{promedio: ?float, calificadas: int}> por colaborador, de las órdenes validadas en el rango */
    private function calidad(array $colaboradorIds, Carbon $desde, Carbon $hasta): array
    {
        if (! $colaboradorIds || ! Schema::hasTable('talento_calificaciones_trabajo')) {
            return [];
        }

        // 8-dic-2026: con la nota de las órdenes en que fue de la cuadrilla, igual que el bono (CalificacionTrabajoService).
        return collect(app(CalificacionTrabajoService::class)->notasDe($colaboradorIds, $desde, $hasta))
            ->map(fn ($notas) => ['promedio' => round(array_sum($notas) / count($notas), 1), 'calificadas' => count($notas)])
            ->all();
    }

    private function delDia(TalentoColaborador $c, Carbon $ini, Carbon $fin, Carbon $hasta): array
    {
        $userId = (int) $c->user_id;
        // El tramo dentro del día (lo abierto, hasta ahora).
        $recortar = function (Carbon $a, ?Carbon $b) use ($ini, $hasta) {
            $b ??= $hasta;

            return [$a->greaterThan($ini) ? $a : $ini, $b->lessThan($hasta) ? $b : $hasta];
        };

        // Jornada: de «Iniciar mi día» a «Terminar mi día» (abierta, hasta ahora).
        $jornadas = DB::table('talento_attendances')->where('colaborador_id', $c->id)
            ->where('check_in_at', '<=', $fin)->where(fn ($q) => $q->whereNull('check_out_at')->orWhere('check_out_at', '>=', $ini))
            ->orderBy('check_in_at')->get(['check_in_at', 'check_out_at']);
        $intervalosJornada = $jornadas->map(fn ($j) => $recortar(Carbon::parse($j->check_in_at), $j->check_out_at ? Carbon::parse($j->check_out_at) : null));

        $tramos = TiemposOrdenService::disponible()
            ? TalentoOrdenTiempo::where('user_id', $userId)->where('inicio_at', '<=', $fin)
                ->where(fn ($q) => $q->whereNull('fin_at')->orWhere('fin_at', '>=', $ini))->get()
            : collect();
        $trayectos = self::disponible()
            ? TalentoTrayecto::where('user_id', $userId)->where('inicio_at', '<=', $fin)
                ->where(fn ($q) => $q->whereNull('fin_at')->orWhere('fin_at', '>=', $ini))->orderBy('inicio_at')->get()
            : collect();

        $jornadaMin = TiemposOrdenService::minutosUnion($intervalosJornada);
        $ordenesMin = TiemposOrdenService::minutosUnion($tramos->map(fn ($t) => $recortar($t->inicio_at, $t->fin_at)));
        $trayectosMin = TiemposOrdenService::minutosUnion($trayectos->map(fn ($t) => $recortar($t->inicio_at, $t->fin_at)));

        $tareas = Task::whereIn('id', $tramos->pluck('tarea_id')->merge($trayectos->pluck('desde_tarea_id'))->merge($trayectos->pluck('hasta_tarea_id'))->filter()->unique())
            ->get(['id', 'title', 'status', 'estimado_minutos', 'minutos_reales', 'motivo_excedido'])->keyBy('id');
        $tiempos = app(TiemposOrdenService::class);

        return [
            'colaborador_id' => $c->id,
            'nombre'         => EquiposService::nombreDe($c),
            'inicio_dia'     => $jornadas->first()?->check_in_at,
            'fin_dia'        => $jornadas->last()?->check_out_at,
            'jornada_min'    => $jornadaMin,
            'ordenes_min'    => $ordenesMin,
            'trayectos_min'  => $trayectosMin,
            'otros_min'      => max(0, $jornadaMin - $ordenesMin - $trayectosMin),
            'ordenes'        => $tramos->groupBy('tarea_id')->map(function ($deLaOrden, $tareaId) use ($tareas, $tiempos, $recortar) {
                $t = $tareas->get($tareaId);
                $real = $t ? ($t->minutos_reales ?? $tiempos->minutosReales($t)) : null;

                return [
                    'id'              => (int) $tareaId,
                    'titulo'          => $t?->title,
                    'estado'          => $t?->status,
                    'suyo_hoy_min'    => TiemposOrdenService::minutosUnion($deLaOrden->map(fn ($x) => $recortar($x->inicio_at, $x->fin_at))),
                    'estimado_min'    => $t?->estimado_minutos !== null ? (int) $t->estimado_minutos : null,
                    'real_min'        => $real,
                    'excedido'        => $t ? $tiempos->excedido($t, $real) : false,
                    'motivo_excedido' => $t?->motivo_excedido,
                ];
            })->values()->all(),
            'trayectos'      => $trayectos->map(fn (TalentoTrayecto $t) => [
                'inicio_at' => $t->inicio_at->toIso8601String(),
                'fin_at'    => $t->fin_at?->toIso8601String(),
                'minutos'   => TiemposOrdenService::minutosUnion(collect([$recortar($t->inicio_at, $t->fin_at)])),
                'motivo'    => $t->fin_motivo,
                'desde'     => $t->desde_tarea_id ? ['id' => $t->desde_tarea_id, 'titulo' => $tareas->get($t->desde_tarea_id)?->title] : null,
                'hasta'     => $t->hasta_tarea_id ? ['id' => $t->hasta_tarea_id, 'titulo' => $tareas->get($t->hasta_tarea_id)?->title] : null,
                'inicio'    => $t->inicio_lat !== null ? [(float) $t->inicio_lat, (float) $t->inicio_lng] : null,
                'fin'       => $t->fin_lat !== null ? [(float) $t->fin_lat, (float) $t->fin_lng] : null,
                'metros'    => $t->inicio_lat !== null && $t->fin_lat !== null
                    ? (int) round(\App\Modules\Addons\Talento\Support\TrazaRecorrido::distancia([[(float) $t->inicio_lat, (float) $t->inicio_lng], [(float) $t->fin_lat, (float) $t->fin_lng]]))
                    : null,
            ])->values()->all(),
        ];
    }
}
