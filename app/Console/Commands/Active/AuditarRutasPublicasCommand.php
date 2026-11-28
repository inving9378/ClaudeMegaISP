<?php

namespace App\Console\Commands\Active;

use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * Auditoría de rutas públicas (#1781, F2b de #1748). SOLO LECTURA: no bloquea nada en runtime.
 *
 * Lista las rutas registradas SIN middleware de autenticación y las separa en:
 *  - listadas: cubiertas por CheckRoutePermission::PUBLIC_ROUTES o config('public_routes.rutas');
 *  - no listadas: públicas sin justificación (hay que revisarlas con Irving o listarlas).
 *
 * Los webhooks (dinero/firmas) quedan fuera de la lista blanca por decisión de Irving: salen
 * marcados «sensible» para revisión explícita, no se justifican solos.
 *
 * Por defecto exit 0 (informe). Con --estricto, exit 1 si hay no listadas (para usarlo como compuerta).
 */
class AuditarRutasPublicasCommand extends Command
{
    protected $signature = 'rutas:auditar-publicas {--estricto : exit 1 si hay rutas públicas no listadas}';

    protected $description = 'Informe de rutas sin auth fuera de la lista blanca (solo lectura; --estricto falla si hay).';

    public function handle(): int
    {
        $lista = array_merge(CheckRoutePermission::PUBLIC_ROUTES, array_keys((array) config('public_routes.rutas', [])));
        $regex = array_map(fn ($r) => '#^' . preg_replace('/\{[^\}]+\}/', '[^/]+', str_replace('**', '.+', $r)) . '$#', $lista);

        $noListadas = [];
        $listadas = 0;
        foreach (Route::getRoutes() as $ruta) {
            $mw = $ruta->gatherMiddleware();
            $tieneAuth = collect($mw)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || str_starts_with($m, 'check_route_permission')));
            if ($tieneAuth) {
                continue;
            }
            $uri = '/' . ltrim($ruta->uri(), '/');
            $cubierta = collect($regex)->contains(fn ($rx) => preg_match($rx, $uri));
            if ($cubierta) {
                $listadas++;
                continue;
            }
            $noListadas[$uri] = implode('|', $ruta->methods());
        }
        ksort($noListadas);

        $this->info("Públicas listadas: {$listadas}. No listadas: " . count($noListadas));
        foreach ($noListadas as $uri => $metodos) {
            $sensible = preg_match('#webhook|openpay|spei|login|reset|password|token#i', $uri) ? ' [sensible: revisar con Irving]' : '';
            $this->line("  {$metodos} {$uri}{$sensible}");
        }

        return ($this->option('estricto') && $noListadas) ? self::FAILURE : self::SUCCESS;
    }
}
