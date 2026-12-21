<?php

namespace App\Modules\Addons\PortalCliente\Middleware;

use App\Modules\Addons\PortalCliente\Models\AppLlave;
use App\Modules\Addons\PortalCliente\Models\PortalClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas de la app de clientes (19-dic-2026): `Authorization: Bearer <llave>` de portal_app_llaves. Deja al cliente en
 * el guard `cliente` solo para esta petición, así las consultas del portal (PortalClientScope) sirven igual.
 */
class AuthPortalApp
{
    public const SIN_SESION = 'Tu sesión terminó. Vuelve a entrar.';

    public function handle(Request $request, Closure $next): Response
    {
        $llave = AppLlave::deLlave((string) $request->bearerToken());
        $cmi = $llave ? PortalClient::find($llave->cliente_portal_id) : null;

        if (! $llave || ! $cmi || ! $cmi->client_id || ! $llave->valida($cmi)) {
            $llave?->delete();

            return response()->json(['message' => self::SIN_SESION], 401);
        }

        Auth::guard('cliente')->setUser($cmi);
        $request->attributes->set('portal_app_llave', $llave);
        if (! $llave->usada_at || $llave->usada_at->lt(now()->subMinutes(5))) {
            $llave->forceFill(['usada_at' => now()])->save();
        }

        return $next($request);
    }
}
