<?php

namespace App\Modules\Addons\MapaRed\Middleware;

use App\Modules\Addons\MapaRed\Support\PermisoEscritura;
use Closure;
use Illuminate\Http\Request;

/**
 * Item #1336 — `mapa_red.escribe:<grupo>`: la ruta que escribe exige uno de los permisos de
 * edición de su grupo (ver PermisoEscritura::GRUPOS), además del mapa_red_view de la URL.
 */
class ExigePermisoEscritura
{
    public function handle(Request $request, Closure $next, string $grupo)
    {
        abort_unless(
            PermisoEscritura::puede($request->user(), PermisoEscritura::permisosDelGrupo($grupo)),
            403,
            PermisoEscritura::MENSAJE
        );

        return $next($request);
    }
}
