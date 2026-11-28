<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoAsistenciaSemana;
use App\Modules\Addons\Talento\Models\TalentoAttendance;
use App\Modules\Addons\Talento\Models\TalentoAusencia;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use Carbon\Carbon;

/**
 * Asistencia y puntualidad de la semana de pago (18-nov-2026, F2 de la regla por puesto, decisiones de David).
 *
 * Cada día laboral de la semana (los de la ficha, o de lunes a sábado) queda como:
 *  - trabajado o retardo: marcó entrada (retardo = después de la hora de entrada + tolerancia);
 *  - falta: el supervisor clasificó el día como falta;
 *  - justificado: vacaciones, permiso, incapacidad o día no laborable (de la empresa o del día marcado);
 *  - sin justificar: no marcó y no hay nada registrado.
 * Los días que todavía no llegan no cuentan.
 *
 * Con la regla de sueldo de su puesto: bono de asistencia si no tuvo faltas ni días sin justificar (y trabajó
 * al menos un día); bono de puntualidad si además no tuvo retardos; descuento por cada retardo, que queda
 * pendiente hasta que un supervisor lo confirme (la penalización nunca se aplica sola). Un día sin justificar
 * quita bonos pero no descuenta sueldo; una ausencia sin goce sí lo descuenta (diasSinGoce()).
 *
 * Se recalcula con cada cálculo de la liquidación de la semana (que no corre si ya está cerrada).
 */
class AsistenciaSemanaService
{
    private const BONOS = ['bonus_asistencia', 'bonus_puntualidad'];

    public function __construct(private TalentoWeeklyRuleEvaluationService $reglas) {}

    public static function mideAsistencia(?TalentoWeeklyRule $regla): bool
    {
        return $regla && ($regla->bono_asistencia !== null || $regla->bono_puntualidad !== null || $regla->descuento_retardo !== null);
    }

    /** Días laborales de la semana de pago (Y-m-d): los de la ficha (1 = lunes … 7 = domingo) o de lunes a sábado. */
    public function diasLaborales(TalentoColaborador $colaborador, array $window): array
    {
        $dias = collect(explode(',', (string) $colaborador->work_days))
            ->map(fn ($d) => (int) trim($d))
            ->filter(fn ($d) => $d >= 1 && $d <= 7);
        if ($dias->isEmpty()) {
            $dias = collect([1, 2, 3, 4, 5, 6]);
        }

        // La semana corre del sábado 18:00 al sábado 18:00: sus días van del domingo al sábado del cierre.
        $fechas = [];
        $fin = Carbon::parse($window['period_end']);
        for ($d = Carbon::parse($window['period_start'])->addDay(); $d->lte($fin); $d->addDay()) {
            if ($dias->contains($d->dayOfWeekIso)) {
                $fechas[] = $d->toDateString();
            }
        }

        return $fechas;
    }

    /**
     * Cómo quedó cada día laboral que ya pasó, y los totales.
     * @return array{dias: array, trabajados: int, retardos: int, justificados: int, faltas: int, sin_justificar: int}
     */
    public function clasificar(TalentoColaborador $colaborador, array $window, ?TalentoWeeklyRule $regla = null): array
    {
        $hoy = now()->toDateString();
        $fechas = array_values(array_filter($this->diasLaborales($colaborador, $window), fn ($f) => $f <= $hoy));
        $r = ['dias' => [], 'trabajados' => 0, 'retardos' => 0, 'justificados' => 0, 'faltas' => 0, 'sin_justificar' => 0];
        if (! $fechas) {
            return $r;
        }
        $desde = $fechas[0];
        $hasta = end($fechas);

        $marcas = TalentoAttendance::where('colaborador_id', $colaborador->id)
            ->whereBetween('check_in_at', [$desde . ' 00:00:00', $hasta . ' 23:59:59'])
            ->orderBy('check_in_at')
            ->get(['check_in_at', 'day_type'])
            ->groupBy(fn ($a) => $a->check_in_at->toDateString());
        $ausencias = TalentoAusencia::queAplicanA($colaborador->id, $desde, $hasta)->get();
        // La hora de entrada de la ficha manda sobre la de la regla.
        $entrada = $colaborador->shift_start ?: $regla?->hora_entrada;
        $tolerancia = (int) ($regla?->tolerancia_min ?? 0);

        foreach ($fechas as $fecha) {
            $delDia = $marcas->get($fecha, collect());
            $ausencia = $ausencias->first(fn ($a) => $a->desde->toDateString() <= $fecha && $a->hasta->toDateString() >= $fecha);
            $trabajo = $delDia->firstWhere('day_type', 'worked');
            $dia = ['fecha' => $fecha, 'estado' => 'sin_justificar', 'motivo' => null, 'entrada' => null, 'sin_goce' => false];

            if ($trabajo) {
                $dia['entrada'] = $trabajo->check_in_at->format('H:i');
                $tarde = $entrada && $trabajo->check_in_at->gt(Carbon::parse($fecha . ' ' . $entrada)->addMinutes($tolerancia));
                $dia['estado'] = $tarde ? 'retardo' : 'trabajado';
            } elseif ($delDia->contains('day_type', 'absent')) {
                $dia['estado'] = 'falta';
            } elseif ($delDia->contains('day_type', 'no_work_company')) {
                $dia['estado'] = 'justificado';
                $dia['motivo'] = 'no_laborable';
            } elseif ($ausencia) {
                $dia['estado'] = 'justificado';
                $dia['motivo'] = $ausencia->tipo;
                $dia['sin_goce'] = ! $ausencia->con_goce;
            }

            $r['dias'][] = $dia;
            $total = ['trabajado' => 'trabajados', 'retardo' => 'trabajados', 'justificado' => 'justificados', 'falta' => 'faltas'][$dia['estado']] ?? 'sin_justificar';
            $r[$total]++;
            if ($dia['estado'] === 'retardo') {
                $r['retardos']++;
            }
        }

        return $r;
    }

    /** Días de la semana cubiertos por una ausencia sin goce de sueldo (se descuentan del sueldo como una falta). */
    public function diasSinGoce(TalentoColaborador $colaborador, array $window): int
    {
        return collect($this->clasificar($colaborador, $window)['dias'])
            ->filter(fn ($d) => $d['estado'] === 'justificado' && $d['sin_goce'])
            ->count();
    }

    /**
     * Calcula la semana y deja los bonos en el ledger. Null si la regla de su puesto no mide asistencia.
     * Va dentro de la transacción del cálculo de la liquidación.
     */
    public function evaluar(TalentoColaborador $colaborador, array $window): ?TalentoAsistenciaSemana
    {
        $user = $colaborador->user;
        $regla = $user ? $this->reglas->reglaDePagoPara($this->reglas->rolesDeNegocio($user), $user->login_user) : null;
        $fila = TalentoAsistenciaSemana::where('colaborador_id', $colaborador->id)
            ->where('week_start', $window['period_start'])
            ->first();

        if (! self::mideAsistencia($regla)) {
            // La regla ya no mide asistencia: se quita lo calculado antes, salvo un descuento ya confirmado.
            if ($fila && $fila->descuento_estado !== 'aplicado') {
                $this->quitarBonos($fila);
                $fila->delete();
            }

            return null;
        }

        $r = $this->clasificar($colaborador, $window, $regla);
        $cumplio = $r['faltas'] === 0 && $r['sin_justificar'] === 0 && $r['trabajados'] > 0;
        $conHora = (bool) ($colaborador->shift_start ?: $regla->hora_entrada);
        $bonoAsistencia = $regla->bono_asistencia !== null && $cumplio ? (float) $regla->bono_asistencia : null;
        $bonoPuntualidad = $regla->bono_puntualidad !== null && $conHora && $cumplio && $r['retardos'] === 0
            ? (float) $regla->bono_puntualidad : null;
        $descuento = $regla->descuento_retardo !== null && $conHora && $r['retardos'] > 0
            ? round($r['retardos'] * (float) $regla->descuento_retardo, 2) : null;

        $fila ??= new TalentoAsistenciaSemana(['colaborador_id' => $colaborador->id, 'week_start' => $window['period_start']]);
        $fila->fill([
            'rule_id'          => $regla->id,
            'week_end'         => $window['period_end'],
            'dias_laborales'   => count($r['dias']),
            'trabajados'       => $r['trabajados'],
            'justificados'     => $r['justificados'],
            'faltas'           => $r['faltas'],
            'sin_justificar'   => $r['sin_justificar'],
            'retardos'         => $r['retardos'],
            'bono_asistencia'  => $bonoAsistencia,
            'bono_puntualidad' => $bonoPuntualidad,
            'detalle'          => $r['dias'],
            'evaluated_at'     => now(),
        ]);
        // Un descuento ya confirmado o descartado no se vuelve a tocar.
        if (! in_array($fila->descuento_estado, ['aplicado', 'descartado'], true)) {
            $fila->descuento_retardos = $descuento;
            $fila->descuento_estado = $descuento ? 'pendiente' : 'no_aplica';
        }
        $fila->save();

        $this->quitarBonos($fila);
        foreach (['bonus_asistencia' => $bonoAsistencia, 'bonus_puntualidad' => $bonoPuntualidad] as $concepto => $monto) {
            if ($monto) {
                TalentoLedgerEntry::registrar([
                    'colaborador_id' => $colaborador->id,
                    'type'           => 'credit',
                    'concept'        => $concepto,
                    'amount'         => $monto,
                    'reference_type' => TalentoAsistenciaSemana::class,
                    'reference_id'   => $fila->id,
                    'period_start'   => $window['period_start'],
                    'period_end'     => $window['period_end'],
                    'notes'          => ($concepto === 'bonus_asistencia' ? 'Bono de asistencia: ' : 'Bono de puntualidad: ') . $regla->name,
                    'created_by'     => User::systemBot()?->id,
                ]);
            }
        }

        return $fila;
    }

    /** Confirma el descuento por retardos: queda como cargo en la semana evaluada. */
    public function confirmarDescuento(TalentoAsistenciaSemana $fila, TalentoColaborador $quien): TalentoAsistenciaSemana
    {
        abort_unless($fila->descuento_estado === 'pendiente' && $fila->descuento_retardos > 0, 422, 'Esta semana no tiene un descuento pendiente.');

        TalentoLedgerEntry::registrar([
            'colaborador_id' => $fila->colaborador_id,
            'type'           => 'debit',
            'concept'        => 'descuento_retardos',
            'amount'         => $fila->descuento_retardos,
            'reference_type' => TalentoAsistenciaSemana::class,
            'reference_id'   => $fila->id,
            'period_start'   => $fila->week_start->toDateString(),
            'period_end'     => $fila->week_end->toDateString(),
            'notes'          => "Descuento por {$fila->retardos} retardo(s), confirmado.",
            'created_by'     => auth()->id(),
        ]);
        $fila->update(['descuento_estado' => 'aplicado', 'confirmado_por' => $quien->id, 'confirmado_at' => now()]);

        return $fila->fresh();
    }

    public function descartarDescuento(TalentoAsistenciaSemana $fila, TalentoColaborador $quien): TalentoAsistenciaSemana
    {
        abort_unless($fila->descuento_estado === 'pendiente', 422, 'Esta semana no tiene un descuento pendiente.');
        $fila->update(['descuento_estado' => 'descartado', 'confirmado_por' => $quien->id, 'confirmado_at' => now()]);

        return $fila->fresh();
    }

    private function quitarBonos(TalentoAsistenciaSemana $fila): void
    {
        TalentoLedgerEntry::where('reference_type', TalentoAsistenciaSemana::class)
            ->where('reference_id', $fila->id)
            ->whereIn('concept', self::BONOS)
            ->delete();
    }
}
