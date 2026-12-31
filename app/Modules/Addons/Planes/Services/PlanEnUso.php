<?php

namespace App\Modules\Addons\Planes\Services;

use Illuminate\Support\Facades\DB;

/**
 * Cuenta cuántos clientes usan un plan, para no borrarlo mientras esté en uso (#3687).
 */
class PlanEnUso
{
    private const TABLAS = [
        'internet' => ['client_internet_services', 'internet_id'],
        'custom' => ['client_custom_services', 'custom_id'],
        'voz' => ['client_voz_services', 'voz_id'],
        'bundle' => ['client_bundle_services', 'bundle_id'],
    ];

    public static function clientes(string $tipo, $planId): int
    {
        [$tabla, $columna] = self::TABLAS[$tipo];

        return (int) DB::table($tabla)->where($columna, $planId)->distinct()->count('client_id');
    }

    /** Mensaje de bloqueo, o null si el plan no lo usa nadie. */
    public static function mensajeBloqueo(string $tipo, $planId): ?string
    {
        $n = self::clientes($tipo, $planId);
        if ($n === 0) {
            return null;
        }

        return "El plan lo usan {$n} " . ($n === 1 ? 'cliente' : 'clientes') . '; márcalo como no disponible.';
    }
}
