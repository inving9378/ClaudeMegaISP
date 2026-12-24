<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Models\User;
use InvalidArgumentException;

/**
 * Item #1336 — qué permiso de edición pide cada escritura del Mapa de Red.
 *
 * El candado por URL (mapa_red_view sobre /mapa-red/** en config/route_permission.php) no
 * distingue verbo: con solo «ver» se podía guardar. Las rutas que escriben piden además uno de
 * los permisos de su grupo (middleware `mapa_red.escribe:<grupo>`), y LayersController revisa el
 * del tipo de elemento. Son los mismos maps_* que la pantalla ya revisa para mostrar cada botón,
 * y como en la pantalla (Permission.js canView) super-administrator y DESARROLLADOR pasan sin
 * revisión (User::isAdmin).
 */
final class PermisoEscritura
{
    /** #1930 — confirmar el paso de una caja de segundo nivel de Proyectos a Red (además de maps_change_classification). */
    public const PERMISO_PASO_RED = 'mapa_red.caja.confirmar_paso_red';

    public const MENSAJE = 'No tienes permiso para hacer este cambio en el Mapa de Red.';

    /** Tipos de elemento (mapared_layers.dialog) con permisos maps_{tipo}_{add|edit|remove}. */
    public const ELEMENTOS = [
        'building', 'client', 'cupboard', 'junction_box', 'kmz', 'note', 'pack',
        'pole', 'region', 'route', 'service_box', 'site', 'source',
    ];

    /** La acometida y el ducto/túnel (#2710) no tienen permisos propios: se gobiernan como ruta. */
    private const ALIAS = ['drop' => 'route', 'ducto_tunel' => 'route'];

    /** Grupos fijos; `elemento-add|edit|remove` se arman desde ELEMENTOS. */
    public const GRUPOS = [
        // Equipos, puertos, conexiones y rutas dentro de un site, gabinete, manga o caja.
        'contenido-site' => ['maps_site_edit', 'maps_cupboard_edit', 'maps_junction_box_edit', 'maps_service_box_edit'],
        // #1399 — alta de equipo desde el catálogo: mismo permiso que editar el contenido del site.
        'equipos' => ['maps_site_edit', 'maps_cupboard_edit', 'maps_junction_box_edit', 'maps_service_box_edit'],
        'empalmes' => ['maps_junction_box_edit', 'maps_site_edit', 'maps_cupboard_edit'],
        // #3229 — catálogo de modelos de caja: quien edita cajas.
        'modelos-caja' => ['maps_service_box_edit', 'maps_junction_box_edit'],
        // #2410 — ficha de la caja de empalme.
        'caja-info' => ['maps_junction_box_edit'],
        'carpeta-add' => ['maps_folder_add'],
        'carpeta-edit' => ['maps_folder_edit'],
        'carpeta-remove' => ['maps_folder_remove'],
        'clasificacion' => ['maps_change_classification'],
        'kmz' => ['maps_kmz_load'],
        // Clientes, potencias y enlaces de servicio de la caja.
        'caja-servicio' => ['maps_service_box_edit'],
        // #3232 — comentarios del historial (servicio o empalme); el controlador exige el de esa caja.
        'caja-comentarios' => ['maps_service_box_edit', 'maps_junction_box_edit'],
        'nap-alta' => ['maps_service_box_add'],
        'ruta-alta' => ['maps_route_add'],
        'ruta-edit' => ['maps_route_edit'],
        'sectores' => ['mapa_red_sectores_manage'],
    ];

    public static function permisosDelGrupo(string $grupo): array
    {
        if (preg_match('/^elemento-(add|edit|remove)$/', $grupo, $m)) {
            return array_values(array_unique(array_map(
                fn (string $tipo) => self::permisoDeElemento($tipo, $m[1]),
                self::ELEMENTOS
            )));
        }

        if (!isset(self::GRUPOS[$grupo])) {
            throw new InvalidArgumentException("Grupo de permisos del Mapa de Red desconocido: {$grupo}");
        }

        return self::GRUPOS[$grupo];
    }

    /** Permiso para crear/editar/borrar un elemento de este tipo; null si el tipo no tiene permisos. */
    public static function permisoDeElemento(?string $dialog, string $accion): ?string
    {
        $tipo = self::ALIAS[$dialog] ?? $dialog;
        if (!in_array($tipo, self::ELEMENTOS, true)) {
            return null;
        }

        // El KMZ no tiene maps_kmz_add: subirlo es maps_kmz_load.
        if ($tipo === 'kmz' && $accion === 'add') {
            return 'maps_kmz_load';
        }

        return "maps_{$tipo}_{$accion}";
    }

    public static function puede(?User $usuario, array $permisos): bool
    {
        if (!$usuario) {
            return false;
        }

        return $usuario->isAdmin() || $usuario->canAny($permisos);
    }

    /** Corta con 403 si el usuario actual no puede crear/editar/borrar elementos de este tipo. */
    public static function exigirElemento(?string $dialog, string $accion): void
    {
        $permiso = self::permisoDeElemento($dialog, $accion);
        $usuario = auth()->user();

        abort_unless(
            $usuario && ($usuario->isAdmin() || ($permiso && $usuario->can($permiso))),
            403,
            self::MENSAJE
        );
    }
}
