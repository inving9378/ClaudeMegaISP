<?php

namespace App\Modules\Addons\MapaRed\Support;

/** #1706 (S10) — permisos del presupuesto óptico de la caja; mismos roles que la tabla de PermisoCaja. */
final class PermisoPresupuesto
{
    public const VER = 'mapa_red.caja.presupuesto.view';
    public const EDITAR = 'mapa_red.caja.presupuesto.editar';
    public const DECLARADA = 'mapa_red.caja.declarada.crear';

    /** @return string[] */
    public static function todos(): array
    {
        return [self::VER, self::EDITAR, self::DECLARADA];
    }
}
