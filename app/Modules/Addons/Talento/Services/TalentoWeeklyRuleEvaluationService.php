<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Payment;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoHealthBonusLog;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRuleEvaluation;
use App\Modules\Addons\Talento\Support\PayWeek;
use App\Services\CalculateBalanceSellerService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Evalúa el desempeño semanal de un colaborador contra la(s) regla(s) que le
 * corresponda(n) por su combinación EXACTA de roles, y deja el resultado como
 * fila(s) en talento_weekly_rule_evaluations.
 *
 * Desde el 2026-10-13 (pedido directo de Irving: cantidad y calidad de señal
 * son dos ejes de negocio INDEPENDIENTES — un técnico puede cumplir cantidad
 * y fallar calidad, o viceversa) un colaborador puede tener MÁS DE UNA
 * evaluación la misma semana, una por cada metric_type con una regla activa
 * que le aplique (ver resolveRule($roleNames, $metricType)). Por eso
 * evaluateColaborador() devuelve una Collection, no una sola fila.
 *
 * Nunca aplica una penalización real por sí solo — solo la deja
 * 'penalty_pending' con lo que la regla sugiere; aplicarla de verdad
 * (descuento real, inmutable) sigue exigiendo que un supervisor la
 * confirme (ver TalentoReglaDesempenoController::confirmarPenalizacion(),
 * que reusa PenaltyService::apply() tal cual).
 *
 * Idempotente: UNIQUE(colaborador_id, week_start, rule_id) en la tabla — una
 * segunda llamada para la misma semana no duplica nada (por regla).
 */
class TalentoWeeklyRuleEvaluationService
{
    // 'Super Administrador' es el duplicado ES del mismo rol 'super-administrator'
    // (ver CLAUDE.md — "Duplicado super-admin ES/EN", pendiente de consolidar en
    // Fase 4) -- se excluye aquí también para no ofrecerlo como combinación de
    // negocio seleccionable, aunque TalentoColaboradorSyncService (otro alcance,
    // sin UI de selección) no lo tenga en su propia constante homónima.
    private const SYSTEM_ROLES = ['super-administrator', 'Super Administrador', 'ADMINISTRADOR_COMPLETO', 'DESARROLLADOR'];

    /**
     * Reglas DEMO (UNI-T J5 #1009): con el interruptor `reglas_demo_aisladas` solo aplican a cuentas
     * demo_*\/prueba_*. Se reconocen por el prefijo «DEMO» de su nombre, no por id: los ids de una
     * instancia no coinciden con los de otra.
     */
    public static function esReglaDemo(TalentoWeeklyRule $rule): bool
    {
        return preg_match('/^\s*DEMO\b/u', (string) $rule->name) === 1;
    }

    public static function esCuentaDemo(?string $loginUser): bool
    {
        return $loginUser !== null && preg_match('/^(demo_|prueba_)/i', $loginUser) === 1;
    }

    /** Roles de negocio de un usuario (sin los roles de sistema). */
    public function rolesDeNegocio(User $user): array
    {
        return $user->getRoleNames()->diff(self::SYSTEM_ROLES)->values()->all();
    }

    /** Regla que resolvería hoy para (roles, metric_type, login); ver resolveRule. */
    public function reglaQueAplicaA(array $roleNames, string $metricType, ?string $loginUser = null, ?bool $aislar = null): ?TalentoWeeklyRule
    {
        return $this->resolveRule($roleNames, $metricType, $loginUser, $aislar);
    }

    public function __construct(private CalculateBalanceSellerService $balanceService) {}

    /** @return Collection<int, TalentoWeeklyRuleEvaluation> */
    public function evaluateColaborador(TalentoColaborador $colaborador, array $week): Collection
    {
        /** @var User|null $user */
        $user = $colaborador->user;
        if (!$user) {
            return collect();
        }

        $roleNames = $user->getRoleNames()->diff(self::SYSTEM_ROLES)->values()->all();
        $login = $user->login_user;

        $metricTypes = TalentoWeeklyRule::active()->distinct()->pluck('metric_type');

        // Reglas que SÍ aplican a este colaborador, una por metric_type en
        // juego. Los metric_types que no le aplican (ej. 'ventas' para un
        // técnico puro) se descartan aquí mismo, ANTES de tocar la BD — no
        // tiene sentido dejar una fila 'no_rule' por cada eje ajeno cada
        // semana para siempre, eso infla la tabla sin ningún dato útil.
        $reglasQueAplican = $metricTypes
            ->map(fn (string $metricType) => $this->resolveRule($roleNames, $metricType, $login))
            ->filter()
            ->values();

        if ($reglasQueAplican->isEmpty()) {
            // Ni una sola regla de ningún eje le aplica (o no hay ninguna
            // regla activa en todo el sistema): se conserva el 'no_rule'
            // original, una sola fila, idempotente por código.
            $eval = $this->evaluateUnaRegla($colaborador, $user, $week, null);
            return $eval ? collect([$eval]) : collect();
        }

        return $reglasQueAplican
            ->map(fn (TalentoWeeklyRule $rule) => $this->evaluateUnaRegla($colaborador, $user, $week, $rule))
            ->filter()
            ->values();
    }

    /**
     * Cómo va la semana EN CURSO contra el mínimo de cada regla que le aplica (aviso del jueves de
     * la app, 3-nov-2026). Solo lee: no crea evaluaciones ni toca el pago. Mide igual que el
     * cierre del domingo (resolveRule + medirUnidades) y deja fuera calidad_senal, que cuenta
     * fallas, no trabajo hecho.
     *
     * @return array<int, array{metrica: string, regla: ?string, unidad: string, actual: int, minimo: int}>
     */
    public function avanceEnCurso(TalentoColaborador $colaborador): array
    {
        $user = $colaborador->user;
        if (! $user) {
            return [];
        }

        $roleNames = $this->rolesDeNegocio($user);
        $week = PayWeek::current();
        $avance = [];

        foreach (TalentoWeeklyRule::active()->distinct()->pluck('metric_type') as $metricType) {
            if ($metricType === 'calidad_senal') {
                continue;
            }
            $rule = $this->resolveRule($roleNames, $metricType, $user->login_user);
            if (! $rule) {
                continue;
            }

            [$prospects, $sales] = $this->medirUnidades($metricType, $user, $colaborador, $week);

            if ($rule->min_prospects !== null) {
                $avance[] = ['metrica' => $metricType, 'regla' => $rule->name, 'unidad' => 'prospectos',
                    'actual' => (int) $prospects, 'minimo' => (int) $rule->min_prospects];
            }
            if ($rule->min_sales !== null) {
                $unidad = match ($metricType) {
                    'tecnico' => 'puntos',
                    'mostrador' => 'pagos registrados',
                    'llamadas' => 'llamadas contestadas',
                    default => 'ventas',
                };
                $avance[] = ['metrica' => $metricType, 'regla' => $rule->name, 'unidad' => $unidad,
                    'actual' => (int) $sales, 'minimo' => (int) $rule->min_sales];
            }
        }

        return $avance;
    }

    private function evaluateUnaRegla(TalentoColaborador $colaborador, User $user, array $week, ?TalentoWeeklyRule $rule): ?TalentoWeeklyRuleEvaluation
    {
        $existing = TalentoWeeklyRuleEvaluation::where('colaborador_id', $colaborador->id)
            ->where('week_start', $week['period_start'])
            ->where('rule_id', $rule?->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        if (!$rule) {
            return TalentoWeeklyRuleEvaluation::create([
                'colaborador_id'  => $colaborador->id,
                'rule_id'         => null,
                'week_start'      => $week['period_start'],
                'week_end'        => $week['period_end'],
                'prospects_count' => 0,
                'sales_count'     => 0,
                'evaluated_at'    => now(),
                'outcome'         => 'no_rule',
            ]);
        }

        if ($rule->metric_type === 'calidad_senal') {
            return $this->evaluarCalidadSenal($colaborador, $week, $rule);
        }

        // Llamadas (29-nov): sin la central no se sabe cuántas contestó; se evalúa en la siguiente corrida
        // en vez de dejarle un 0 que lo penalice.
        if ($rule->metric_type === 'llamadas' && ! app(LlamadasAtendidasService::class)->deColaborador($colaborador->id, $this->ventanaDePago($week))['leido']) {
            Log::warning("Reglas semanales: no se pudo leer la central; la regla de llamadas de #{$colaborador->id} se evalúa después.");
            return null;
        }

        [$prospects, $sales] = $this->medirUnidades($rule->metric_type, $user, $colaborador, $week);

        $base = [
            'colaborador_id'   => $colaborador->id,
            'rule_id'          => $rule->id,
            'week_start'       => $week['period_start'],
            'week_end'         => $week['period_end'],
            'prospects_count'  => $prospects,
            'sales_count'      => $sales,
            'evaluated_at'     => now(),
        ] + $this->metaRef($rule, $week);

        $belowFloor = ($rule->min_prospects !== null && $prospects < $rule->min_prospects)
            || ($rule->min_sales !== null && $sales < $rule->min_sales);

        if ($belowFloor) {
            $type = $rule->penaltyType;
            return TalentoWeeklyRuleEvaluation::create($base + [
                'outcome'          => 'penalty_pending',
                'penalty_type_id'  => $rule->penalty_type_id,
                'penalty_amount'   => $type?->amount,
            ]);
        }

        $meetsCeiling = $rule->bonus_prospects_threshold !== null || $rule->bonus_sales_threshold !== null;
        $overCeiling = $meetsCeiling
            && ($rule->bonus_prospects_threshold === null || $prospects >= $rule->bonus_prospects_threshold)
            && ($rule->bonus_sales_threshold === null || $sales >= $rule->bonus_sales_threshold);

        if ($overCeiling) {
            $eval = TalentoWeeklyRuleEvaluation::create($base + [
                'outcome'               => 'bonus',
                'bonus_amount_applied'  => $rule->bonus_amount,
            ]);
            $this->aplicarBonoAlLedger($eval);
            return $eval;
        }

        return TalentoWeeklyRuleEvaluation::create($base + ['outcome' => 'meets_quota']);
    }

    /**
     * UNI-T M2d: meta/versión vigente (mínimo semanal del eje de la regla) que acompañó a la evaluación.
     * Apagado (metas_m2=false) devuelve [] y la fila queda byte a byte como antes. Solo anota: no altera el resultado.
     */
    private function metaRef(TalentoWeeklyRule $rule, array $week): array
    {
        if (! config('unificacion.metas_m2')) {
            return [];
        }
        $roles = TalentoWeeklyRule::normalizeRoles($rule->roles ?? []);
        sort($roles);
        $meta = app(MetaService::class)->resolver(
            'minimo_semanal_'.$rule->metric_type,
            $roles ? ['rol' => implode('+', $roles)] : [],
            $week['period_end']
        );

        return $meta ? ['meta_id' => $meta->id, 'meta_version' => $meta->version] : [];
    }

    /**
     * Calidad de señal (dBm) — eje INVERTIDO respecto a cantidad: aquí
     * "unidades" = número de instalaciones de la semana con pérdida de señal
     * FUERA del umbral de ESTA regla (violaciones), reusando el `loss_db` ya
     * calculado por HealthBonusService (TalentoHealthBonusLog, per-OT,
     * existe desde antes de esta fase) — nunca se recalcula la pérdida de
     * señal en paralelo. Más violaciones = peor (al revés que cantidad, donde
     * más es mejor), así que el piso/techo también se leen al revés:
     *   - min_sales (reusado) = violaciones mínimas que YA penalizan.
     *   - bonus_sales_threshold (reusado) = violaciones máximas toleradas
     *     para ganar el bono (típicamente 0 = "cero instalaciones fuera de
     *     rango esta semana").
     * Sin NINGUNA instalación medible esta semana (loss_db registrado, sea
     * cual sea su valor) -> 'sin_datos', nunca bono/penalización: no hay
     * evidencia de calidad buena NI mala, y "0 instalaciones = 0
     * violaciones" premiaría a quien no trabajó nada esa semana.
     */
    private function evaluarCalidadSenal(TalentoColaborador $colaborador, array $week, TalentoWeeklyRule $rule): TalentoWeeklyRuleEvaluation
    {
        $logs = TalentoHealthBonusLog::where('colaborador_id', $colaborador->id)
            ->whereNotNull('loss_db')
            ->whereDate('checked_at', '>=', $week['period_start'])
            ->whereDate('checked_at', '<=', $week['period_end'])
            ->get(['loss_db']);

        $base = [
            'colaborador_id'   => $colaborador->id,
            'rule_id'          => $rule->id,
            'week_start'       => $week['period_start'],
            'week_end'         => $week['period_end'],
            'prospects_count'  => 0,
            'evaluated_at'     => now(),
        ] + $this->metaRef($rule, $week);

        if ($logs->isEmpty()) {
            return TalentoWeeklyRuleEvaluation::create($base + ['sales_count' => 0, 'outcome' => 'sin_datos']);
        }

        $maxLossDb = $rule->max_loss_db !== null ? (float) $rule->max_loss_db : 1.0;
        $violaciones = $logs->filter(fn ($log) => (float) $log->loss_db > $maxLossDb)->count();

        $base['sales_count'] = $violaciones;

        $penalizaDesde = $rule->min_sales; // violaciones mínimas que ya penalizan
        if ($penalizaDesde !== null && $violaciones >= $penalizaDesde) {
            $type = $rule->penaltyType;
            return TalentoWeeklyRuleEvaluation::create($base + [
                'outcome'          => 'penalty_pending',
                'penalty_type_id'  => $rule->penalty_type_id,
                'penalty_amount'   => $type?->amount,
            ]);
        }

        $bonoHasta = $rule->bonus_sales_threshold; // violaciones máximas toleradas para el bono
        if ($bonoHasta !== null && $violaciones <= $bonoHasta) {
            $eval = TalentoWeeklyRuleEvaluation::create($base + [
                'outcome'              => 'bonus',
                'bonus_amount_applied' => $rule->bonus_amount,
            ]);
            $this->aplicarBonoAlLedger($eval);
            return $eval;
        }

        return TalentoWeeklyRuleEvaluation::create($base + ['outcome' => 'meets_quota']);
    }

    /**
     * Un bono de regla semanal YA NO es informativo (decisión de Irving,
     * 2026-10-14: "los bonos no son informativos, suman a lo que gana en
     * la semana") — se escribe de inmediato como CRÉDITO real del ledger,
     * mismo patrón (concept='bonus', reference_type/reference_id para
     * idempotencia) que ya usa ProjectBonusService::award() para el bono
     * de proyecto. A diferencia de una penalización (PenaltyService::
     * apply(), que exige confirmación humana de un supervisor —
     * "nadie se auto-penaliza/auto-confirma"), un bono se AUTO-aplica al
     * momento de evaluarse: mismo criterio que ya usa HealthBonusService
     * para su bono de calidad por OT (dar de más no exige el mismo candado
     * de confianza que descontar). Idempotente por reference_id: si esta
     * evaluación ya tiene su crédito escrito (ej. un reintento del comando
     * semanal), no duplica nada.
     */
    private function aplicarBonoAlLedger(TalentoWeeklyRuleEvaluation $eval): void
    {
        if ($eval->outcome !== 'bonus' || ! $eval->bonus_amount_applied) {
            return;
        }

        $yaAplicado = TalentoLedgerEntry::where('reference_type', TalentoWeeklyRuleEvaluation::class)
            ->where('reference_id', $eval->id)
            ->exists();
        if ($yaAplicado) {
            return;
        }

        // UNI-T I5 (#1056): compatibilidad con otros incentivos (motor único de main). Apagado = como hoy.
        if (config('unificacion.interruptores.bono_semanal_compat_i5', false)) {
            $compat = app(\App\Services\IncentiveCompatibilityService::class);
            $userId = TalentoColaborador::whereKey($eval->colaborador_id)->value('user_id');
            $previos = $compat->otorgadosPrevios(
                'talento',
                $userId ? (int) $userId : null,
                Carbon::parse($eval->week_start)->toDateString(),
                Carbon::parse($eval->week_end)->toDateString()
            );
            if (! $compat->aplicable('talento', $previos)) {
                return;
            }
        }

        TalentoLedgerEntry::registrar([
            'colaborador_id' => $eval->colaborador_id,
            'type'           => 'credit',
            'concept'        => 'bonus',
            'amount'         => $eval->bonus_amount_applied,
            'reference_type' => TalentoWeeklyRuleEvaluation::class,
            'reference_id'   => $eval->id,
            'period_start'   => Carbon::parse($eval->week_start)->toDateString(),
            'period_end'     => Carbon::parse($eval->week_end)->toDateString(),
            'notes'          => 'Bono por regla de desempeño: ' . ($eval->rule?->name ?? 'regla semanal'),
            'created_by'     => User::systemBot()?->id,
        ]);
    }

    /**
     * "Unidades" de la semana según el metric_type de la regla que le
     * corresponda al colaborador. Devuelve siempre [prospects, sales] para
     * no tocar el resto de evaluateColaborador() (floor/ceiling/bono ya
     * comparan solo esos dos números) — 'tecnico'/'mostrador' solo llenan
     * el segundo (reusando la columna sales_count), dejando prospects en 0
     * porque no aplica.
     *
     * 'tecnico' cuenta lo MISMO que el pago: los puntos de trabajos validados
     * dentro de la ventana PayWeek (Sáb 18:00 → Sáb 18:00), vía
     * LiquidationService::countBillableUnits(), el punto único que ya comparten la
     * liquidación y el desglose de "Mi dinero". Antes contaba órdenes completadas
     * por fecha de creación y la cuota del pago son puntos validados: con 36 de
     * piso en las dos, un técnico podía quedar penalizado por producir poco y a la
     * vez cobrar sobreproducción (2026-10-20, se decidió alinear la regla al pago).
     * 'mostrador' cuenta los pagos que capturó (add_by = este usuario) dentro de
     * la misma ventana PayWeek (21-dic-2026; antes por días completos, ver abajo).
     *
     * ⚠️ (Para 'ventas'.) $week['period_start']/['period_end'] son strings de FECHA sola
     * ('Y-m-d', para las columnas week_start/week_end), NO los instantes
     * precisos del corte de PayWeek (start_instant/end_instant, Sáb 18:00).
     * whereBetween() con esas fechas desnudas interpretaría el límite
     * superior como medianoche, recortando todo lo hecho entre 00:00 y
     * 18:00 del sábado de cierre. Se usa whereDate() (día calendario
     * completo) en su lugar — EXACTO el mismo criterio que ya usa
     * CalculateBalanceSellerService::getProspects()/getSales() para
     * 'ventas' (ver más abajo). 'mostrador' también lo usaba hasta el 21-dic-2026, y así el pago capturado
     * un sábado contaba en las dos semanas que tocan ese sábado; ahora usa los instantes del corte.
     */
    /** La semana con los instantes del corte de pago (Sáb 18:00), aunque llegue solo con fechas. */
    private function ventanaDePago(array $week): array
    {
        return isset($week['start_instant'], $week['end_instant'])
            ? $week
            : PayWeek::boundsFor(Carbon::parse($week['period_start'])->addDay());
    }

    private function medirUnidades(string $metricType, User $user, TalentoColaborador $colaborador, array $week): array
    {
        if ($metricType === 'tecnico') {
            // Mismos instantes del corte que la liquidación; si llega una semana solo
            // con fechas, se rearma igual que lo hace el cálculo del pago.
            $puntos = app(LiquidationService::class)->countBillableUnits($colaborador->id, $this->ventanaDePago($week))['total'];
            return [0, (int) $puntos];
        }

        if ($metricType === 'llamadas') {
            // Las mismas llamadas que suman puntos al pago (LlamadasAtendidasService), contadas una por una.
            return [0, app(LlamadasAtendidasService::class)->deColaborador($colaborador->id, $this->ventanaDePago($week))['llamadas']];
        }

        if ($metricType === 'mostrador') {
            // Con el corte del pago (Sáb 18:00), como 'tecnico' y 'llamadas' (21-dic-2026). Por días completos de
            // sábado a sábado, el pago capturado un sábado contaba en dos semanas seguidas.
            $w = $this->ventanaDePago($week);
            $pagos = (int) Payment::where('add_by', $user->id)
                ->whereBetween('created_at', [$w['start_instant'], $w['end_instant']])
                ->count();
            return [0, $pagos];
        }

        $prospects = $this->balanceService->getProspects($user, $week['period_start'], $week['period_end']);
        $sales = $this->balanceService->getSales($user, $week['period_start'], $week['period_end'])->count();
        return [$prospects, $sales];
    }

    /**
     * Busca la regla activa de ESTE metric_type cuyo conjunto de roles
     * coincide EXACTO con $roleNames. Si no hay match exacto, toma entre las
     * reglas cuyo conjunto de roles sea subconjunto de $roleNames la de MÁS
     * roles (la más específica); empate -> la más reciente (id mayor). El
     * filtro por metric_type es lo que permite que un técnico tenga a la vez
     * una regla de cantidad Y una de calidad activas sin pisarse.
     */
    private function resolveRule(array $roleNames, string $metricType, ?string $loginUser = null, ?bool $aislar = null): ?TalentoWeeklyRule
    {
        return $this->masEspecifica(TalentoWeeklyRule::active()->where('metric_type', $metricType)->get(), $roleNames, $loginUser, $aislar);
    }

    /**
     * Regla que pone el sueldo de quien tiene estos roles (17-nov-2026, regla de pago por puesto): entre las
     * activas con sueldo base, menos las de calidad de señal, la que mejor coincide con sus roles, con el
     * mismo criterio que resolveRule(). Ver ReglaDePagoService.
     */
    public function reglaDePagoPara(array $roleNames, ?string $loginUser = null): ?TalentoWeeklyRule
    {
        $reglas = TalentoWeeklyRule::active()
            ->where('metric_type', '!=', 'calidad_senal')
            ->whereNotNull('base_salary')
            ->get();

        return $this->masEspecifica($reglas, $roleNames, $loginUser);
    }

    /** Exacta gana; si no, la de más roles entre las que son subconjunto de los suyos; empate, la más reciente. */
    private function masEspecifica(Collection $reglas, array $roleNames, ?string $loginUser = null, ?bool $aislar = null): ?TalentoWeeklyRule
    {
        $userRoles = TalentoWeeklyRule::normalizeRoles($roleNames);

        $candidate = null;
        $candidateSize = -1;

        $aislarDemo = ($aislar ?? config('unificacion.interruptores.reglas_demo_aisladas', false))
            && !self::esCuentaDemo($loginUser);

        foreach ($reglas as $rule) {
            if ($aislarDemo && self::esReglaDemo($rule)) {
                continue; // regla DEMO: no aplica a cuentas operativas
            }
            $ruleRoles = TalentoWeeklyRule::normalizeRoles($rule->roles ?? []);
            if (empty($ruleRoles)) {
                continue;
            }

            if ($ruleRoles === $userRoles) {
                return $rule; // match exacto, gana siempre
            }

            $isSubset = empty(array_diff($ruleRoles, $userRoles));
            if (!$isSubset) {
                continue;
            }

            $size = count($ruleRoles);
            if ($size > $candidateSize || ($size === $candidateSize && $rule->id > $candidate->id)) {
                $candidate = $rule;
                $candidateSize = $size;
            }
        }

        return $candidate;
    }
}
