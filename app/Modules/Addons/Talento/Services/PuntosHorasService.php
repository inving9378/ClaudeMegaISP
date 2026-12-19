<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Support\PayWeek;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 17-dic-2026 (jefe de planta externa): puntos por horas para las bonificaciones.
 *
 * Desde 2027 la semana laboral es de 46 horas, así que la meta es de 46 puntos por semana. La meta se cambia en
 * pantalla.
 * - Cada orden terminada y validada vale sus horas estimadas: 1 h 30 min = 1.5 puntos, 4 h = 4 puntos.
 * - Si la cerró en menos tiempo, cuenta igual lo estimado. Lo que se ahorró es la eficiencia: estimado − real.
 * - La semana es la de pago (PayWeek, sábado 18:00 a sábado 18:00), por la fecha de validación, igual que la
 *   liquidación. Lo cerrado en la semana y todavía sin validar se muestra aparte como «por validar».
 * - Cada integrante de la orden (responsable y auxiliares) recibe sus horas: todos trabajaron ese tiempo.
 * - La garantía de un trabajo propio (tasks.garantia_de_tarea_id) no da puntos: se lista aparte.
 * - Reloj dudoso: si el tiempo real es menor a la cuarta parte de lo estimado, casi siempre la orden se inició al final
 *   (en la copia de prod del 17-dic, órdenes de 8 h con 2 min reales). Da sus puntos, pero no entra a las horas ahorradas:
 *   se cuenta aparte para que el jefe pida iniciar la orden al llegar.
 *
 * Solo MIDE: no paga ni cambia la liquidación (countBillableUnits sigue siendo el conteo del pago). El monto del
 * bono se decide después, junto con la calidad.
 */
class PuntosHorasService
{
    public const CLAVE_META = 'talento_meta_puntos_semana';
    public const META_POR_OMISION = 46.0;
    /** Menos de esta fracción de lo estimado = el reloj se inició tarde; no cuenta para las horas ahorradas. */
    public const FRACCION_REAL_MINIMA = 0.25;

    public static function relojDudoso(?int $estimado, ?int $real): bool
    {
        return $estimado && $real !== null && $real < $estimado * self::FRACCION_REAL_MINIMA;
    }

    public function meta(): float
    {
        $v = DB::table('settings')->where('key', self::CLAVE_META)->value('value');

        return is_numeric($v) && (float) $v > 0 ? (float) $v : self::META_POR_OMISION;
    }

    public function guardarMeta(float $meta): float
    {
        $meta = round(max(1, min(168, $meta)), 1);
        DB::table('settings')->updateOrInsert(['key' => self::CLAVE_META], ['value' => (string) $meta, 'updated_at' => now()]);

        return $meta;
    }

    /** Puntos = horas estimadas, con un decimal (90 min = 1.5). */
    public static function puntosDe(?int $minutos): float
    {
        return $minutos ? round($minutos / 60, 2) : 0.0;
    }

    /**
     * La semana de pago que contiene $en (hoy por omisión), por persona.
     *
     * @return array{periodo: array, meta: float, personas: array<int, array>}
     */
    public function semana(?Carbon $en = null, ?int $colaboradorId = null): array
    {
        $b = PayWeek::boundsFor(($en ?? now())->copy());
        [$ini, $fin] = [$b['start_instant'], $b['end_instant']];
        $meta = $this->meta();

        $ordenes = $this->ordenes($ini, $fin);
        $userIds = $ordenes->flatMap(fn ($o) => $o->user_ids)->unique()->values();
        $colaboradores = TalentoColaborador::query()->whereIn('user_id', $userIds)->with('user')
            ->when($colaboradorId, fn ($q) => $q->where('id', $colaboradorId))
            ->get()->keyBy('user_id');

        $personas = $colaboradores->map(function (TalentoColaborador $c) use ($ordenes, $meta, $ini, $fin) {
            $suyas = $ordenes->filter(fn ($o) => in_array((int) $c->user_id, $o->user_ids, true));
            $validadas = $suyas->filter(fn ($o) => $o->validada_en_semana && ! $o->garantia);
            $porValidar = $suyas->filter(fn ($o) => ! $o->validated_at && ! $o->garantia);
            $conReal = $validadas->filter(fn ($o) => $o->estimado_minutos && $o->minutos_reales !== null
                && ! self::relojDudoso((int) $o->estimado_minutos, (int) $o->minutos_reales));
            $dudosas = $validadas->filter(fn ($o) => self::relojDudoso($o->estimado_minutos !== null ? (int) $o->estimado_minutos : null,
                $o->minutos_reales !== null ? (int) $o->minutos_reales : null));
            $puntos = round($validadas->sum(fn ($o) => self::puntosDe($o->estimado_minutos)), 2);
            $estimadoConReal = (int) $conReal->sum('estimado_minutos');
            $real = (int) $conReal->sum('minutos_reales');

            return [
                'colaborador_id'      => $c->id,
                'nombre'              => EquiposService::nombreDe($c),
                'puntos'              => $puntos,
                'por_validar'         => round($porValidar->sum(fn ($o) => self::puntosDe($o->estimado_minutos)), 2),
                'meta'                => $meta,
                'avance_pct'          => (int) min(999, round($puntos / $meta * 100)),
                'faltan'              => round(max(0, $meta - $puntos), 2),
                // Eficiencia: de las validadas con tiempo real, cuánto menos (o más) tardó que lo estimado.
                'horas_estimadas'     => round($estimadoConReal / 60, 2),
                'horas_reales'        => round($real / 60, 2),
                'horas_ahorradas'     => round(($estimadoConReal - $real) / 60, 2),
                'reloj_dudoso'        => $dudosas->count(),
                'ordenes'             => $validadas->count(),
                'ordenes_por_validar' => $porValidar->count(),
                'sin_estimado'        => $suyas->filter(fn ($o) => ! $o->estimado_minutos && ! $o->garantia)->count(),
                'garantias'           => $suyas->filter(fn ($o) => $o->garantia)->count(),
                'detalle'             => $suyas->sortBy(fn ($o) => $o->validated_at ?? $o->finish_at)->map(fn ($o) => [
                    'id'          => $o->id,
                    'tipo'        => $o->tipo,
                    'estimado_min'=> $o->estimado_minutos !== null ? (int) $o->estimado_minutos : null,
                    'real_min'    => $o->minutos_reales !== null ? (int) $o->minutos_reales : null,
                    'puntos'      => $o->garantia ? 0 : self::puntosDe($o->estimado_minutos),
                    'reloj_dudoso'=> self::relojDudoso($o->estimado_minutos !== null ? (int) $o->estimado_minutos : null,
                        $o->minutos_reales !== null ? (int) $o->minutos_reales : null),
                    'estado'      => $o->garantia ? 'garantia' : ($o->validated_at ? 'validada' : 'por_validar'),
                    'cerrada_at'  => $o->finish_at,
                    'validada_at' => $o->validated_at,
                ])->values()->all(),
            ];
        })->sortBy('nombre')->values()->all();

        return [
            'periodo'  => [
                'inicio' => $ini->toDateTimeString(),
                'fin'    => $fin->toDateTimeString(),
                'desde'  => $b['period_start'],
                'hasta'  => $b['period_end'],
            ],
            'meta'     => $meta,
            'personas' => $personas,
        ];
    }

    /**
     * Órdenes terminadas que cuentan en la semana: las validadas en la semana y las cerradas en la semana que siguen
     * sin validar. Cada una con los usuarios que la hicieron.
     */
    private function ordenes(Carbon $ini, Carbon $fin): Collection
    {
        if (! Schema::hasColumn('tasks', 'estimado_minutos')) {
            return collect();
        }
        $garantia = Schema::hasColumn('tasks', 'garantia_de_tarea_id');
        $filas = DB::table('tasks as t')
            ->leftJoin('talento_work_order_types as ty', 'ty.id', '=', 't.talento_type_id')
            ->whereNotNull('t.talento_type_id')
            ->where('t.status', 'Done')
            ->when(Schema::hasColumn('tasks', 'deleted_at'), fn ($q) => $q->whereNull('t.deleted_at'))
            ->where(fn ($q) => $q->whereBetween('t.validated_at', [$ini, $fin])
                ->orWhere(fn ($q) => $q->whereNull('t.validated_at')->whereBetween('t.finish_at', [$ini, $fin])))
            ->get(array_filter([
                't.id', 't.estimado_minutos', 't.minutos_reales', 't.validated_at', 't.finish_at', 'ty.name as tipo',
                $garantia ? 't.garantia_de_tarea_id' : null,
            ]));
        if ($filas->isEmpty()) {
            return collect();
        }
        $usuarios = DB::table('task_user')->whereIn('task_id', $filas->pluck('id'))->get(['task_id', 'user_id'])
            ->groupBy('task_id');

        return $filas->map(function ($o) use ($usuarios, $ini, $fin) {
            $o->user_ids = ($usuarios[$o->id] ?? collect())->pluck('user_id')->map(fn ($u) => (int) $u)->unique()->values()->all();
            $o->garantia = ! empty($o->garantia_de_tarea_id);
            $o->validada_en_semana = $o->validated_at
                && Carbon::parse($o->validated_at)->betweenIncluded($ini, $fin);

            return $o;
        });
    }
}
