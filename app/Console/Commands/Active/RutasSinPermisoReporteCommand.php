<?php

namespace App\Console\Commands\Active;

use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * #1748 F3 / #1770 — Reporte (solo lectura, nunca bloquea) de rutas que pasan por
 * check_route_permission pero que no están en ningún patrón de config/route_permission.php
 * ni en la lista blanca (PUBLIC_ROUTES + config/public_routes.php). Usa la misma conversión
 * ruta→regex del middleware, así que no puede divergir de lo que él decide.
 */
class RutasSinPermisoReporteCommand extends Command
{
    protected $signature = 'rutas:sin-permiso {--json : Salida JSON para el circuito}';

    protected $description = 'Reporta rutas con check_route_permission sin patrón ni lista blanca (solo lectura; siempre exit 0)';

    public function handle(): int
    {
        $mw = new CheckRoutePermission();
        $convertir = new \ReflectionMethod($mw, 'convertRouteToRegex');
        $convertir->setAccessible(true);

        $regexes = [];
        $patrones = [];
        foreach ((array) config('route_permission') as $lista) {
            foreach ((array) $lista as $p) {
                $patrones[] = $p;
            }
        }
        $patrones = array_merge(
            $patrones,
            CheckRoutePermission::PUBLIC_ROUTES,
            array_keys((array) config('public_routes.rutas', []))
        );
        foreach (array_unique($patrones) as $p) {
            $regexes[] = $convertir->invoke($mw, $p);
        }

        $filas = [];
        foreach (Route::getRoutes() as $ruta) {
            if (!in_array('check_route_permission', (array) $ruta->getAction('middleware'), true)) {
                continue;
            }
            $path = '/' . ltrim($ruta->uri(), '/');
            $cubierta = false;
            foreach ($regexes as $re) {
                if (preg_match($re, $path)) {
                    $cubierta = true;
                    break;
                }
            }
            if (!$cubierta) {
                $filas[$path] = [
                    'ruta' => $path,
                    'metodos' => implode('|', array_diff($ruta->methods(), ['HEAD'])),
                    'modulo' => explode('/', trim($path, '/'))[0] ?: '(raíz)',
                ];
            }
        }
        $filas = array_values($filas);
        usort($filas, fn ($a, $b) => [$a['modulo'], $a['ruta']] <=> [$b['modulo'], $b['ruta']]);

        if ($this->option('json')) {
            $this->line(json_encode(['total' => count($filas), 'rutas' => $filas], JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        $this->info('Rutas con check_route_permission sin patrón ni lista blanca: ' . count($filas));
        if ($filas) {
            $this->table(['Módulo', 'Ruta', 'Métodos'], array_map(fn ($f) => [$f['modulo'], $f['ruta'], $f['metodos']], $filas));
        }
        $this->comment('Solo reporte: no bloquea ni modifica permisos.');

        return self::SUCCESS;
    }
}
