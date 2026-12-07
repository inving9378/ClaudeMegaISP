<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoCalificacionTrabajo;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoLedgerEntry;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;
use App\Modules\Addons\Talento\Support\OrdenEquipo;

/**
 * Calidad del trabajo calificada por el supervisor (18-nov-2026, F2c, decisión de David): al validar una orden
 * le pone de 1 a 5 al responsable. Si la regla de sueldo del puesto trae bono_calificacion, la semana paga ese
 * bono cuando el promedio de sus órdenes calificadas (validadas en la semana) llega a calificacion_minima.
 * Las órdenes validadas sin calificación no cuentan para el promedio (la app la manda desde la 1.34).
 */
class CalificacionTrabajoService
{
    public function __construct(private TalentoWeeklyRuleEvaluationService $reglas) {}

    /**
     * Si la regla del puesto del responsable usa la calificación: la pantalla de validar pide las estrellas.
     * 7-dic-2026 (jefe de planta externa): en sus órdenes también, para medir la calidad junto con los tiempos; sin
     * bono_calificacion en la regla, la calificación solo se guarda y se ve (no cambia el pago).
     */
    public function pide(Task $task): bool
    {
        return $this->reglaDe($this->responsable($task))?->bono_calificacion !== null
            || \App\Modules\Addons\Talento\Support\PlantaExterna::esOrden($task);
    }

    public function calificacionDe(int $tareaId): ?int
    {
        return TalentoCalificacionTrabajo::where('tarea_id', $tareaId)->value('calificacion');
    }

    public function calificar(Task $task, int $calificacion, ?int $userId): ?TalentoCalificacionTrabajo
    {
        abort_unless($calificacion >= 1 && $calificacion <= 5, 422, 'La calificación va de 1 a 5.');
        $responsable = $this->responsable($task);
        if (! $responsable) {
            return null;
        }

        return TalentoCalificacionTrabajo::updateOrCreate(
            ['tarea_id' => $task->id],
            ['colaborador_id' => $responsable->id, 'calificacion' => $calificacion, 'calificado_por' => $userId]
        );
    }

    /** Bono de la semana por la calidad del trabajo. Va dentro del cálculo de la liquidación. */
    public function evaluar(TalentoColaborador $colaborador, array $window): void
    {
        TalentoLedgerEntry::where('colaborador_id', $colaborador->id)
            ->where('concept', 'bonus_calidad_trabajo')
            ->where('period_start', $window['period_start'])
            ->where('period_end', $window['period_end'])
            ->delete();

        $regla = $this->reglaDe($colaborador);
        if (! $regla || (float) $regla->bono_calificacion <= 0) {
            return;
        }

        $notas = TalentoCalificacionTrabajo::where('colaborador_id', $colaborador->id)
            ->whereIn('tarea_id', Task::whereNotNull('validated_at')
                ->whereBetween('validated_at', [$window['start_instant'], $window['end_instant']])
                ->select('id'))
            ->pluck('calificacion');
        if ($notas->isEmpty()) {
            return;
        }

        $promedio = round($notas->avg(), 2);
        $minimo = (float) ($regla->calificacion_minima ?? 4);
        if ($promedio < $minimo) {
            return;
        }

        TalentoLedgerEntry::registrar([
            'colaborador_id' => $colaborador->id,
            'type'           => 'credit',
            'concept'        => 'bonus_calidad_trabajo',
            'amount'         => (float) $regla->bono_calificacion,
            'reference_type' => TalentoWeeklyRule::class,
            'reference_id'   => $regla->id,
            'period_start'   => $window['period_start'],
            'period_end'     => $window['period_end'],
            'notes'          => "Calidad del trabajo: promedio {$promedio} en {$notas->count()} órdenes (mínimo {$minimo}).",
            'created_by'     => User::systemBot()?->id,
        ]);
    }

    private function responsable(Task $task): ?TalentoColaborador
    {
        $userId = OrdenEquipo::responsableUserId($task);

        return $userId ? TalentoColaborador::with('user.roles')->where('user_id', $userId)->first() : null;
    }

    private function reglaDe(?TalentoColaborador $colaborador): ?TalentoWeeklyRule
    {
        $user = $colaborador?->user;

        return $user ? $this->reglas->reglaDePagoPara($this->reglas->rolesDeNegocio($user), $user->login_user) : null;
    }
}
