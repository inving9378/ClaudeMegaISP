<?php

namespace App\Http;
use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\ConvertNullStrings::class,
        // WAF ligero anti-inyección SQL — aplica a TODAS las rutas (web, api y módulos).
        // Config: config/sql_guard.php. Defensa primaria por identificador: App\Support\Security\QueryGuard.
        \App\Http\Middleware\SqlInjectionProtection::class,
        // #1458 — medición por petición; no hace nada con config('rendimiento.registro') apagado.
        \App\Http\Middleware\RegistroRendimiento::class,
        // Cuenta de solo consulta (rol «Solo lectura»): aquí atrapa las peticiones con token (app y API,
        // muchas fuera del grupo 'api'); las de sesión las revisa la copia del grupo 'web', que ya sabe la ruta.
        \App\Http\Middleware\SoloLectura::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\TrackLastVisitedRoute::class,
            // Bloqueo proporcional por documento tipo firma pendiente (item #9990804).
            // Kill switch OFF por default (config('talento.bloqueo_firma_pendiente_enabled')).
            \App\Modules\Addons\Talento\Middleware\BloqueoDocumentoPendienteMiddleware::class,
            // Cuenta de solo consulta: ve todo, no cambia nada (ver App\Http\Middleware\SoloLectura).
            \App\Http\Middleware\SoloLectura::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'auth' => \App\Modules\Core\Auth\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        // Exige que ESTA instalación tenga el rol pedido ('operador'|'cliente').
        // Segunda barrera del blindaje de módulos de operador (ver App\Support\RolInstancia).
        'rol.instancia' => \App\Http\Middleware\RequiereRolInstancia::class,
        'guest' => \App\Modules\Core\Auth\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,

        'check_route_permission' => \App\Modules\Core\Auth\Middleware\CheckRoutePermission::class,

        // Spatie role / permission middlewares — necesarios para `role:DESARROLLADOR`
        // (rutas del módulo addon-devtools y similares).
        'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
        'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
        'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,

        // Registra cada hit a /api/megafamilia/* en api_mobile_logs (terminable).
        'log_api_mobile' => \App\Modules\Core\Configuracion\Middleware\LogApiMobileAccess::class,

        // Fuerza Accept: application/json para rutas API fuera del grupo `api`
        // de Laravel. Sin esto, los errores de validación y auth devuelven 302.
        'force_json' => \App\Http\Middleware\ForceJsonResponse::class,

        // Persiste la última ruta visitada por el usuario (para post-login redirect inteligente).
        'track_last_route' => \App\Http\Middleware\TrackLastVisitedRoute::class,

        // Item #1159: clave Bearer de las consultas públicas /api/externo/* (`clave.externa:cobertura`).
        'clave.externa' => \App\Http\Middleware\ClaveApiExterna::class,
    ];
}
