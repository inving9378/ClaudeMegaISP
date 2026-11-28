<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #1696 — tabla de permisos de la «Caja de servicio» (decisión de Irving, S0 #1695). Fuente única: la migración que
 * los crea, config/route_permission.php, las rutas y docs/mapared/caja-servicio.md salen de esta lista.
 * acción (slug de la ruta) => permiso Spatie. Los que terminan en `.view` son de lectura.
 */
final class PermisoCaja
{
    public const ACCIONES = [
        'ficha-editar' => 'mapa_red.caja.editar',
        'entrada-agregar' => 'mapa_red.caja.entrada.crear',
        'entrada-troncal' => 'mapa_red.caja.entrada.editar',
        'entrada-quitar' => 'mapa_red.caja.entrada.eliminar',
        'charola-crear' => 'mapa_red.caja.charola.crear',
        'charola-hilos' => 'mapa_red.caja.charola.editar',
        'charola-quitar' => 'mapa_red.caja.charola.eliminar',
        'fusionar' => 'mapa_red.caja.fusion.crear',
        'fusion-deshacer' => 'mapa_red.caja.fusion.eliminar',
        'corte-marcar' => 'mapa_red.caja.corte.crear',
        'corte-quitar' => 'mapa_red.caja.corte.eliminar',
        'splitter-crear' => 'mapa_red.caja.splitter.crear',
        'splitter-quitar' => 'mapa_red.caja.splitter.eliminar',
        'cascada-crear' => 'mapa_red.caja.cascada.crear',
        'cascada-deshacer' => 'mapa_red.caja.cascada.eliminar',
        'cliente-declarar' => 'mapa_red.caja.cliente.crear',
        'cliente-editar' => 'mapa_red.caja.cliente.editar',
        'salida-fusionar' => 'mapa_red.caja.salida.editar',
        'salida-liberar' => 'mapa_red.caja.salida.eliminar',
        'reserva-crear' => 'mapa_red.caja.reserva.crear',
        'reserva-quitar' => 'mapa_red.caja.reserva.eliminar',
        'cable-ocultar' => 'mapa_red.caja.cable.editar',
        'encender' => 'mapa_red.caja.encender.crear',
    ];

    /** Permisos de lectura (algunos los consumen solo los botones de S2..S8). */
    public const VISTA = [
        'mapa_red.caja.view',
        'mapa_red.caja.diagrama.view',
        'mapa_red.caja.plano.view',
        'mapa_red.caja.zona.view',
        'mapa_red.caja.olt.view',
        'mapa_red.caja.potencia.view',
    ];

    /** «Crear caja»: el alta de la caja sigue por el flujo existente (nap-alta); el permiso queda listo para su botón. */
    public const CREAR_CAJA = 'mapa_red.caja.crear';

    /**
     * ¿Puede este usuario hacer esa acción de la caja? Admin, desarrollador y superadministrador pasan siempre, como en
     * PermisoMedicion. Hace falta revisarlo en el controlador: en config/route_permission.php el comodín
     * `/mapa-red/**` de mapa_red_view también cubre las rutas de la caja, y CheckRoutePermission las deja pasar con
     * cualquiera de los dos permisos. Sin esta revisión, quitarle a un rol una acción en Roles no la bloqueaba.
     */
    public static function puede(?\App\Models\User $u, string $permiso): bool
    {
        if ($u === null || $permiso === '') {
            return false;
        }
        if ($u->isAdmin() || $u->isDevelopment() || $u->isSuperAdmin()) {
            return true;
        }

        return $u->can($permiso);
    }

    public const MENSAJE = 'No tienes permiso para esta acción de la caja.';

    /** @return string[] todos los permisos de la caja */
    public static function todos(): array
    {
        return array_values(array_unique([...self::VISTA, self::CREAR_CAJA, ...array_values(self::ACCIONES)]));
    }

    /** Escritura = no termina en `.view`. */
    public static function esEscritura(string $permiso): bool
    {
        return ! str_ends_with($permiso, '.view');
    }
}
