<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoCompensationRuleHistory;
use App\Modules\Addons\Talento\Models\TalentoWeeklyRule;

/**
 * Qué regla de pago le toca a un colaborador (17-nov-2026, pedido de Irving). La regla se crea una vez en
 * Reglas de desempeño para un puesto (rol en Administración) y la reciben todos los de ese puesto; la
 * pestaña Compensación de la ficha solo le pone a alguien una regla propia cuando es excepción.
 *
 * Decide el último renglón del historial (talento_compensation_rule_history) hasta la fecha:
 *  - con datos: regla propia (las asignaciones de antes, con su regla de catálogo, también lo son);
 *  - sin datos («vuelve a la de su puesto») o sin renglones: la regla de su puesto, si la hay.
 *
 * Punto único: liquidación, desglose de «Mi dinero», tablero, puntuación, app y ficha leen de aquí.
 * Los datos van con la forma de la copia del historial (name, base_salary, period, weekly_quota_units).
 */
class ReglaDePagoService
{
    public function __construct(private TalentoWeeklyRuleEvaluationService $reglas) {}

    /**
     * @param  \DateTimeInterface|string|null  $hasta  Fecha de corte del historial; null = lo último.
     * @return array{origen: string, nombre: string, regla_id: ?int, desde: ?string, data: array}|null
     */
    public function vigente(int $colaboradorId, $hasta = null): ?array
    {
        $renglon = TalentoCompensationRuleHistory::where('colaborador_id', $colaboradorId)
            ->when($hasta, fn ($q) => $q->where('assigned_at', '<=', $hasta))
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->first();

        if ($renglon && $renglon->data) {
            return [
                'origen'   => 'propia',
                'nombre'   => $renglon->data['name'] ?? 'Regla propia',
                'regla_id' => $renglon->rule_id,
                'desde'    => $renglon->assigned_at?->toDateString(),
                'data'     => $renglon->data,
            ];
        }

        $user = TalentoColaborador::with('user.roles')->find($colaboradorId)?->user;
        $regla = $user
            ? $this->reglas->reglaDePagoPara($this->reglas->rolesDeNegocio($user), $user->login_user)
            : null;

        return $regla ? [
            'origen'   => 'puesto',
            'nombre'   => $regla->name,
            'regla_id' => $regla->id,
            // Desde cuándo valen los montos de la regla del puesto: su último cambio.
            'desde'    => $regla->updated_at?->toDateString(),
            'data'     => self::datosDe($regla),
        ] : null;
    }

    /** Solo los datos de la regla vigente (sueldo y cuota), o null si no tiene. */
    public function datos(int $colaboradorId, $hasta = null): ?array
    {
        return $this->vigente($colaboradorId, $hasta)['data'] ?? null;
    }

    /** La regla del puesto con la forma de la copia del historial. */
    public static function datosDe(TalentoWeeklyRule $regla): array
    {
        return [
            'name'               => $regla->name,
            'base_salary'        => (float) $regla->base_salary,
            'period'             => 'weekly',
            // La cuota del pago es el mínimo de puntos de la regla; las de mostrador y ventas no pagan por punto.
            'weekly_quota_units' => $regla->metric_type === 'tecnico' ? (int) $regla->min_sales : 0,
        ];
    }
}
