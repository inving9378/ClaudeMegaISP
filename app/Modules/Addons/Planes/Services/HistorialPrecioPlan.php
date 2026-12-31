<?php

namespace App\Modules\Addons\Planes\Services;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Historial de cambios de precio de los planes (#3697). Sin tabla nueva: cada cambio queda en
 * `activity_log` con `log_name='planes'`, el plan como sujeto y `precio_anterior`/`precio_nuevo` en properties.
 */
class HistorialPrecioPlan
{
    public const LOG = 'planes';

    /** Anota el cambio solo si el precio de verdad cambió. Devuelve true si escribió. */
    public static function registrar(Model $plan, $precioAnterior, $precioNuevo): bool
    {
        if (is_null($precioAnterior) || is_null($precioNuevo) || round((float) $precioAnterior, 2) === round((float) $precioNuevo, 2)) {
            return false;
        }
        $a = number_format((float) $precioAnterior, 2, '.', '');
        $n = number_format((float) $precioNuevo, 2, '.', '');

        activity(self::LOG)
            ->performedOn($plan)
            ->causedBy(auth()->user())
            ->withProperties(['precio_anterior' => $a, 'precio_nuevo' => $n])
            ->event('precio')
            ->log("Cambio de precio: {$a} → {$n}");

        return true;
    }

    /** Últimos cambios de precio del plan, del más reciente al más viejo. */
    public static function ultimos(Model $plan, int $limite = 10): array
    {
        return Activity::query()
            ->where('log_name', self::LOG)
            ->where('event', 'precio')
            ->where('subject_type', $plan->getMorphClass())
            ->where('subject_id', $plan->getKey())
            ->latest('id')
            ->limit($limite)
            ->get()
            ->map(fn ($a) => [
                'fecha' => optional($a->created_at)->format('d/m/Y H:i'),
                'anterior' => $a->getExtraProperty('precio_anterior'),
                'nuevo' => $a->getExtraProperty('precio_nuevo'),
                'usuario' => optional($a->causer)->name,
            ])->all();
    }
}
