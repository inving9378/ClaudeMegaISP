<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Models\User;

/**
 * #1660 — permisos de las mediciones de potencia, separados de los de editar el mapa (decisión de Irving, 18-nov).
 * Admin, desarrollo y super-admin pasan igual que en CheckRoutePermission.
 */
class PermisoMedicion
{
    public const REGISTRAR = 'mapa_red_medicion_registrar';
    public const MARCAR_DUDOSA = 'mapa_red_medicion_marcar_dudosa';

    private static function total(?User $u): bool
    {
        return $u !== null && ($u->isAdmin() || $u->isDevelopment() || $u->isSuperAdmin());
    }

    /** Registrar y corregir SUS mediciones. */
    public static function puedeRegistrar(?User $u): bool
    {
        return self::total($u) || ($u?->can(self::REGISTRAR) ?? false);
    }

    /** Supervisor: ve todas las mediciones y marca una como dudosa (sin borrarla). */
    public static function puedeMarcar(?User $u): bool
    {
        return self::total($u) || ($u?->can(self::MARCAR_DUDOSA) ?? false);
    }
}
