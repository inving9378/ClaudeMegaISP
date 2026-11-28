<?php

namespace App\Modules\Addons\Talento\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reintentos de la app sin duplicar (23-nov-2026). Lo que el técnico hace sin señal se guarda en el teléfono y
 * se reintenta al volver la conexión; si la primera vez el servidor sí lo guardó pero la respuesta no llegó, el
 * reintento trae la misma cabecera X-Idempotencia y aquí se devuelve la respuesta de la primera vez, sin volver
 * a ejecutarlo. Solo para cambios (POST/PUT/PATCH/DELETE) con respuesta 2xx; por usuario; 7 días.
 */
class IdempotenciaAppMiddleware
{
    public const CABECERA = 'X-Idempotencia';

    private const DIAS = 7;

    public function handle(Request $request, Closure $next): Response
    {
        $llave = $request->header(self::CABECERA);
        if ($request->isMethodSafe() || ! is_string($llave) || $llave === '' || strlen($llave) > 80 || ! $request->user()) {
            return $next($request);
        }

        $clave = 'talento-idem:' . $request->user()->getAuthIdentifier() . ':' . sha1($llave);
        if ($previa = Cache::get($clave)) {
            return response($previa['contenido'], $previa['estado'], [
                'Content-Type'         => $previa['tipo'],
                'X-Idempotencia-Usada' => '1',
            ]);
        }

        $respuesta = $next($request);
        if ($respuesta->isSuccessful()) {
            Cache::put($clave, [
                'estado'    => $respuesta->getStatusCode(),
                'contenido' => $respuesta->getContent(),
                'tipo'      => $respuesta->headers->get('Content-Type', 'application/json'),
            ], now()->addDays(self::DIAS));
        }

        return $respuesta;
    }
}
