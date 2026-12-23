<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRuleEvaluation;
use App\Modules\Addons\Talento\Support\PayWeek;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Talento › Rendimiento de Mostrador (21-dic-2026, pedido de Irving: «que se sincronice con las reglas de desempeño»):
 * cómo va cada persona de Mostrador contra la regla de su puesto. Solo LEE; no evalúa ni toca el pago.
 *
 * Cuenta lo mismo que la regla: las llamadas de grupo contestadas (LlamadasAtendidasService::contar) y los pagos que
 * capturó dentro del periodo, que en una semana de pago es la misma ventana que usa TalentoWeeklyRuleEvaluationService.
 * La regla se elige igual (reglaQueAplicaA / reglaDePagoPara). Las semanas que ya se evaluaron traen su resultado de
 * talento_weekly_rule_evaluations.
 *
 * Puntaje de 0 a 100: el promedio de qué tanto llega a cada mínimo de su regla (llamadas, pagos y atención, cada uno
 * hasta 100). 100 = cumple todo = 5 estrellas. Sin nada que medir en su regla, no hay puntaje.
 */
class AvanceContraReglaService
{
    /** Lo que mide una regla de Mostrador, en el orden en que se muestra. */
    public const METRICAS = [
        'llamadas'  => ['nombre' => 'Llamadas', 'unidad' => 'llamadas de grupo contestadas'],
        'mostrador' => ['nombre' => 'Pagos', 'unidad' => 'pagos capturados'],
    ];

    public function __construct(private TalentoWeeklyRuleEvaluationService $reglas) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $personas  filas de RendimientoMostradorService (user_id,
     *         colaborador_id, llamadas_grupo, pagos, encuestas, calificacion)
     * @param  string  $tipo  'semana' (en curso) | 'semana_anterior' | 'rango'
     * @return array<int, array<string, mixed>>  user_id => cómo va contra su regla
     */
    public function deLaLista(Collection $personas, Carbon $desde, Carbon $hasta, string $tipo): array
    {
        if ($personas->isEmpty()) {
            return [];
        }

        $usuarios     = User::with('roles:id,name')->whereIn('id', $personas->pluck('user_id'))->get(['id', 'login_user'])->keyBy('id');
        $evaluaciones = $this->evaluaciones($personas->pluck('colaborador_id')->filter(), $desde, $hasta, $tipo);
        $dias         = self::dias($desde, $hasta);

        $r = [];
        foreach ($personas as $p) {
            $u = $usuarios[$p['user_id']] ?? null;
            $r[$p['user_id']] = $u ? $this->dePersona($p, $u, $evaluaciones->get($p['colaborador_id'], collect()), $tipo, $dias) : self::sinRegla();
        }

        return $r;
    }

    /**
     * Las semanas que ya se evaluaron, de la más reciente a la más vieja (sin las «no tenía regla»).
     *
     * @return array<int, array<string, mixed>>
     */
    public function semanasDe(int $colaboradorId, Carbon $hasta, int $cuantas = 8): array
    {
        return TalentoWeeklyRuleEvaluation::with('rule:id,name,metric_type')
            ->where('colaborador_id', $colaboradorId)
            ->where('outcome', '!=', 'no_rule')
            ->whereDate('week_start', '<=', $hasta->toDateString())
            ->orderByDesc('week_start')
            ->limit($cuantas * 3)
            ->get()
            ->groupBy(fn ($e) => $e->week_start->toDateString())
            ->take($cuantas)
            ->map(fn (Collection $g, string $inicio) => [
                'desde'      => $inicio,
                'hasta'      => $g->first()->week_end->toDateString(),
                'resultados' => $g->map(fn ($e) => [
                    'metrica'   => $e->rule?->metric_type,
                    'regla'     => $e->rule?->name,
                    'resultado' => $e->outcome,
                    'contadas'  => (int) $e->sales_count,
                    'descuento' => $e->penalty_amount !== null ? (float) $e->penalty_amount : null,
                    'bono'      => $e->bonus_amount_applied !== null ? (float) $e->bonus_amount_applied : null,
                ])->values()->all(),
            ])->values()->all();
    }

    /** @param Collection<int, TalentoWeeklyRuleEvaluation> $evaluadas las de esta persona en el periodo */
    private function dePersona(array $p, User $u, Collection $evaluadas, string $tipo, int $dias): array
    {
        $roles = $this->reglas->rolesDeNegocio($u);
        $metas = [];

        foreach (self::METRICAS as $metrica => $info) {
            $regla = $this->reglas->reglaQueAplicaA($roles, $metrica, $u->login_user);
            if (! $regla || ($regla->min_sales === null && $regla->bonus_sales_threshold === null)) {
                continue;
            }
            $actual = $metrica === 'llamadas' ? $p['llamadas_grupo'] : $p['pagos'];
            // Por lo que mide y no por el id: si la regla se cambió después, la semana ya evaluada sigue contando.
            $suyas   = $evaluadas->filter(fn ($e) => $e->rule?->metric_type === $metrica);
            $metas[] = $this->meta($metrica, $info, $regla, $actual, $suyas, $tipo, $dias);
        }

        $deSueldo = $this->reglas->reglaDePagoPara($roles, $u->login_user);
        $atencion = $deSueldo && (float) $deSueldo->bono_atencion > 0 ? self::atencion($deSueldo, $p) : null;

        $partes = collect($metas)->pluck('pct')->filter(fn ($x) => $x !== null);
        if ($atencion && $atencion['pct'] !== null) {
            $partes->push($atencion['pct']);
        }
        $puntaje = $partes->isEmpty() ? null : (int) round($partes->avg() * 100);
        $nombres = collect($metas)->pluck('regla')->push($atencion['regla'] ?? null)->filter()->unique()->values();

        return [
            'tiene'     => $metas !== [] || $atencion !== null,
            'nombres'   => $nombres->all(),
            'metas'     => $metas,
            'atencion'  => $atencion,
            'puntaje'   => $puntaje,
            'estrellas' => $puntaje === null ? null : round($puntaje / 20, 1),
        ];
    }

    private function meta(string $metrica, array $info, TalentoWeeklyRule $regla, ?int $actual, Collection $evaluadas, string $tipo, int $dias): array
    {
        $minimo    = $regla->min_sales;
        $bonoDesde = $regla->bonus_sales_threshold;
        $semanal   = $tipo !== 'rango';
        // En un rango, lo que le tocaría en esos días al ritmo del mínimo semanal.
        $esperado = $minimo === null ? null : ($semanal ? $minimo : (int) ceil($minimo * $dias / 7));
        $base     = $esperado ?? ($semanal ? $bonoDesde : null);

        $estado = match (true) {
            $actual === null                                     => 'sin_dato',
            $esperado !== null && $actual < $esperado            => 'debajo',
            $semanal && $bonoDesde !== null && $actual >= $bonoDesde => 'bono',
            default                                              => 'cumple',
        };

        $pen = $regla->penaltyType;
        $evaluada = $tipo === 'semana_anterior' ? $evaluadas->first() : null;

        return [
            'metrica'      => $metrica,
            'nombre'       => $info['nombre'],
            'unidad'       => $info['unidad'],
            'regla'        => $regla->name,
            'actual'       => $actual,
            'minimo'       => $minimo,
            'esperado'     => $esperado,
            'bono_desde'   => $bonoDesde,
            'bono'         => $regla->bonus_amount !== null ? (float) $regla->bonus_amount : null,
            'penalizacion' => $pen ? ['nombre' => $pen->name, 'monto' => $pen->amount !== null ? (float) $pen->amount : null] : null,
            'estado'       => $estado,
            'pct'          => $actual === null || ! $base ? null : round(min($actual / $base, 1), 3),
            // Semana pasada: lo que decidió el cierre de la semana (y con cuántas contó, por si no coincide).
            'resultado'    => $evaluada?->outcome,
            'contadas'     => $evaluada ? (int) $evaluada->sales_count : null,
            // …y el dinero que dejó ese cierre (no el de la regla hoy: pudo cambiar después).
            'cierre'       => $evaluada ? [
                'bono'      => $evaluada->bonus_amount_applied !== null ? (float) $evaluada->bonus_amount_applied : null,
                'descuento' => $evaluada->penalty_amount !== null ? (float) $evaluada->penalty_amount : null,
            ] : null,
            // Rango: las semanas que ya se evaluaron dentro.
            'semanas'      => $tipo === 'rango' ? [
                'evaluadas'    => $evaluadas->count(),
                'cumplio'      => $evaluadas->whereIn('outcome', ['meets_quota', 'bonus'])->count(),
                'bono'         => $evaluadas->where('outcome', 'bonus')->count(),
                'penalizacion' => $evaluadas->whereIn('outcome', ['penalty_pending', 'penalty_applied'])->count(),
            ] : null,
        ];
    }

    /** Bono de atención (EncuestaAtencionService::evaluar): el promedio de las encuestas contra el mínimo. */
    private static function atencion(TalentoWeeklyRule $regla, array $p): array
    {
        $minimo   = (float) ($regla->atencion_minima ?? 4);
        $promedio = $p['calificacion'];

        return [
            'regla'     => $regla->name,
            'bono'      => (float) $regla->bono_atencion,
            'minimo'    => $minimo,
            'promedio'  => $promedio,
            'encuestas' => (int) $p['encuestas'],
            'estado'    => $promedio === null ? 'sin_encuestas' : ($promedio >= $minimo ? 'cumple' : 'debajo'),
            'pct'       => $promedio === null ? null : round(min($promedio / $minimo, 1), 3),
        ];
    }

    /** @return Collection<int, Collection<int, TalentoWeeklyRuleEvaluation>> colaborador_id => sus evaluaciones */
    private function evaluaciones(Collection $fichas, Carbon $desde, Carbon $hasta, string $tipo): Collection
    {
        if ($tipo === 'semana' || $fichas->isEmpty()) {
            return collect();   // la semana en curso todavía no se evalúa
        }

        $q = TalentoWeeklyRuleEvaluation::with('rule:id,metric_type')
            ->whereIn('colaborador_id', $fichas->values())->where('outcome', '!=', 'no_rule');
        if ($tipo === 'semana_anterior') {
            $q->whereDate('week_start', PayWeek::boundsFor(Carbon::parse($desde))['period_start']);
        } else {
            // Las semanas que cerraron dentro del rango.
            $q->whereDate('week_end', '>=', $desde->toDateString())->whereDate('week_end', '<=', $hasta->toDateString());
        }

        return $q->get()->groupBy('colaborador_id');
    }

    /** Días del periodo que ya pasaron (al menos uno): lo que toca al ritmo del mínimo semanal. */
    private static function dias(Carbon $desde, Carbon $hasta): int
    {
        $fin = $hasta->copy()->min(Carbon::now());

        return max(1, (int) ceil($desde->diffInSeconds($fin, false) / 86400));
    }

    private static function sinRegla(): array
    {
        return ['tiene' => false, 'nombres' => [], 'metas' => [], 'atencion' => null, 'puntaje' => null, 'estrellas' => null];
    }
}
