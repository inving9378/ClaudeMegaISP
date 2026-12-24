<?php

namespace App\Providers;

use App\Models\Marketing\Lead;
use App\Models\User;
use App\Modules\Core\ModuleManager\Services\ModuleManagerService;
use App\Observers\Marketing\LeadObserver;
use App\Observers\UserVoipObserver;
use App\Services\MikrotikService;
use Illuminate\Support\ServiceProvider;
use GuzzleHttp\Client;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->registerModuleProviders();

        $this->app->singleton(MikrotikService::class, function ($app) {
            return new MikrotikService();
        });

        // Item #534 — el binding 'migrator' vive por string key (no por FQCN),
        // así que el auto-wiring por reflexión no lo resuelve; se inyecta explícito.
        $this->app->singleton(
            \App\Services\MigrationGuardService::class,
            fn ($app) => new \App\Services\MigrationGuardService($app['migrator'])
        );

        // Timbrado CFDI 4.0 — Facturama solo si está habilitado (#117); si no, stub nulo
        $this->app->singleton(
            \App\Services\Finance\Timbrado\TimbradoServiceInterface::class,
            fn () => config('services.facturama.enabled')
                ? new \App\Services\Finance\Timbrado\FacturamaTimbradoService()
                : new \App\Services\Finance\Timbrado\NullTimbradoService()
        );

        // ── OLT drivers (B1b-4) ──────────────────────────────────────────────
        // Binding global intacto: todo el código existente sigue resolviendo
        // SmartOltDriver al pedir OltDriverInterface. NO tocar.
        $this->app->singleton(
            \App\Services\OltDriver\OltDriverInterface::class,
            \App\Services\OltDriver\SmartOltDriver::class
        );

        // Alias SmartOltDriver::class → mismo singleton que el binding global.
        $this->app->singleton(
            \App\Services\OltDriver\SmartOltDriver::class,
            fn($app) => $app->make(\App\Services\OltDriver\OltDriverInterface::class)
        );

        // HuaweiDriver: cadena TelnetSession → HuaweiTransport → HuaweiDriver
        // configurada desde config/services.php (OLT_HUAWEI_* en .env).
        // Si las credenciales no están configuradas, se usa un NullSession que
        // lanza RuntimeException en el primer intento de I/O.
        $this->app->bind(
            \App\Services\OltDriver\Huawei\HuaweiDriver::class,
            function ($app, array $params = []) {
                $cfg  = config('services.huawei_olt', []);
                // Por OLT (#1605): olt_id = olts.id (misma clave de candado que el cron),
                // host/puerto y nombre de prompt de esa OLT.
                if (($params['olt'] ?? null) instanceof \App\Models\Olt) {
                    $cfg = \App\Services\OltDriver\Huawei\HuaweiOltConfig::paraOlt($params['olt'], $cfg);
                }
                $host = trim((string) ($cfg['host']     ?? ''));
                $user = trim((string) ($cfg['username'] ?? ''));
                $pass = (string)       ($cfg['password'] ?? '');

                $session = ($host !== '' && $user !== '' && $pass !== '')
                    ? new \App\Services\OltDriver\Huawei\TelnetSession($cfg)
                    : new class implements \App\Services\OltDriver\Huawei\SessionInterface {
                        public function write(string $data): void
                        {
                            throw new \RuntimeException(
                                'HuaweiDriver: OLT_HUAWEI_HOST / USER / PASS no configurados en .env'
                            );
                        }
                        public function readUntil(string $prompt, int $timeout = 30): string
                        {
                            throw new \RuntimeException(
                                'HuaweiDriver: OLT_HUAWEI_HOST / USER / PASS no configurados en .env'
                            );
                        }
                        public function close(): void {}
                      };

                $transport = new \App\Services\OltDriver\Huawei\HuaweiTransport(
                    config:  $cfg,
                    session: $session,
                );

                return new \App\Services\OltDriver\Huawei\HuaweiDriver(
                    transport: $transport,
                    config:    $cfg,
                );
            }
        );

        // Manager per-OLT — resuelve el driver correcto según Olt::$driver.
        $this->app->singleton(
            \App\Services\OltDriver\OltDriverManager::class,
            fn($app) => new \App\Services\OltDriver\OltDriverManager($app)
        );

        $this->app->singleton('SmartOlt', function () {
            // Credenciales: BD (olt_smartolt_config) tiene precedencia sobre .env.
            $dbCfg  = \App\Models\OltSmartoltConfig::isConfigured()
                ? \App\Models\OltSmartoltConfig::current()
                : null;

            $domain = $dbCfg ? $dbCfg->api_domain : config('services.smartolt.domain');
            $token  = $dbCfg ? $dbCfg->api_token  : config('services.smartolt.token');

            $data = [
                'base_uri' => "https://{$domain}.smartolt.com/api/",
                'headers'  => ['X-Token' => $token],
                'verify'   => config('services.smartolt.verify_ssl'),
                'connect_timeout' => (float) config('services.smartolt.connect_timeout', 10),
                'timeout'         => (float) config('services.smartolt.timeout', 120),
            ];
            if (config('services.smartolt.proxy') !== null) {
                $data['proxy'] = config('services.smartolt.proxy');
            }
            // Con la red en solo lectura (config/red.php) solo salen consultas (GET).
            $data['handler'] = \GuzzleHttp\HandlerStack::create();
            $data['handler']->push(\App\Support\Red\SoloLectura::middlewareSoloConsultas('SmartOLT'), 'red-solo-lectura');
            return new Client($data);
        });
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // View::share('configLayout', …) y View::share('logoMeganet', …)
        // se movieron a app/Modules/Core/Layout/ModuleServiceProvider::boot().
        // #1458 — N+1: solo se registra en log, nunca lanza; solo con su interruptor.
        if (config('rendimiento.registro') && config('rendimiento.lazy_loading')) {
            \Illuminate\Database\Eloquent\Model::preventLazyLoading();
            \Illuminate\Database\Eloquent\Model::handleLazyLoadingViolationUsing(function ($model, $relation) {
                \Illuminate\Support\Facades\Log::channel('rendimiento')->warning('lazy_loading', [
                    'modelo' => get_class($model), 'relacion' => $relation,
                ]);
            });
        }

        Lead::observe(LeadObserver::class);
        \App\Models\Marketing\Message::observe(\App\Observers\Marketing\MessageObserver::class);

        // Embajadores Meganet
        \App\Models\Client::observe(\App\Observers\ClientObserver::class);

        // VoIP: ciclo de vida de extensión al cambiar estado del usuario
        User::observe(UserVoipObserver::class);

        // Banner persistente de conciliación en el listado de clientes:
        // inyecta el conteo de tickets de conciliación abiertos (motor de cobro nativo).
        \Illuminate\Support\Facades\View::composer(
            'meganet.module.client.index',
            \App\Modules\Addons\Payments\View\Composers\ReconciliationBannerComposer::class
        );

        // Item #534 — guardrail de migraciones: `php artisan migrate` (cualquier
        // flujo, manual o circuito) pasa por GuardedMigrateCommand antes de correr.
        // Solo enforcea en dev (MigrationGuardService::shouldEnforce), fail-open
        // si git no está disponible. Ver app/Services/MigrationGuardService.php.
        $this->app->extend(
            \Illuminate\Database\Console\Migrations\MigrateCommand::class,
            fn ($command, $app) => new \App\Console\Commands\GuardedMigrateCommand(
                $app['migrator'],
                $app[\Illuminate\Contracts\Events\Dispatcher::class]
            )
        );

        // Item #2553 — `migrate:rollback`/`reset`/`refresh`/`fresh` con `--env=testing` se niegan si la
        // base resuelta no termina en `_test` (en los slots las DB_* del .env principal vienen
        // exportadas y ganan sobre .env.testing: el rollback caía en dev). `migrate` lo revisa
        // GuardedMigrateCommand. Ver App\Console\Commands\Concerns\NiegaBaseDeDevEnPruebas.
        $this->app->extend(\Illuminate\Database\Console\Migrations\RollbackCommand::class, fn ($c, $app) => new class($app['migrator']) extends \Illuminate\Database\Console\Migrations\RollbackCommand {
            use \App\Console\Commands\Concerns\NiegaBaseDeDevEnPruebas;

            public function handle()
            {
                return $this->negadoEnEntornoDePruebas() ?? parent::handle();
            }
        });
        $this->app->extend(\Illuminate\Database\Console\Migrations\ResetCommand::class, fn ($c, $app) => new class($app['migrator']) extends \Illuminate\Database\Console\Migrations\ResetCommand {
            use \App\Console\Commands\Concerns\NiegaBaseDeDevEnPruebas;

            public function handle()
            {
                return $this->negadoEnEntornoDePruebas() ?? parent::handle();
            }
        });
        $this->app->extend(\Illuminate\Database\Console\Migrations\RefreshCommand::class, fn () => new class extends \Illuminate\Database\Console\Migrations\RefreshCommand {
            use \App\Console\Commands\Concerns\NiegaBaseDeDevEnPruebas;

            public function handle()
            {
                return $this->negadoEnEntornoDePruebas() ?? parent::handle();
            }
        });
        $this->app->extend(\Illuminate\Database\Console\Migrations\FreshCommand::class, fn () => new class extends \Illuminate\Database\Console\Migrations\FreshCommand {
            use \App\Console\Commands\Concerns\NiegaBaseDeDevEnPruebas;

            public function handle()
            {
                return $this->negadoEnEntornoDePruebas() ?? parent::handle();
            }
        });

        // Item #171 — el botón "Run migrations" de la pantalla de error de Ignition llama
        // Artisan::call('migrate') desde una ruta web (POST /_ignition/execute-solution),
        // sin terminal y sin GuardedMigrateCommand de por medio. La única traba previa era
        // la línea IGNITION_ENABLE_RUNNABLE_SOLUTIONS=false en el .env (no versionado,
        // compartido entre worktrees): se perdió una vez y el 24-ago ese botón aplicó 290
        // migraciones sin freno. Se fuerza aquí en código, atado al mismo shouldEnforce()
        // del guardrail de arriba, para que no dependa de que el .env conserve esa línea.
        if ($this->app->make(\App\Services\MigrationGuardService::class)->shouldEnforce()) {
            config(['ignition.enable_runnable_solutions' => false]);
        }

        // Debugbar solo para el rol DESARROLLADOR (ver DebugbarSoloDesarrolladores).
        // Tiene que quedar al final de la pila global, dentro de InjectDebugbar, que
        // Debugbar agrega en su propio boot: booted() asegura que este va después.
        // Debugbar es dependencia de desarrollo: sin el paquete no se registra nada.
        if (! $this->app->runningInConsole() && $this->app->bound(\Barryvdh\Debugbar\LaravelDebugbar::class)) {
            $this->app->booted(fn () => $this->app->make(\Illuminate\Contracts\Http\Kernel::class)
                ->pushMiddleware(\App\Http\Middleware\DebugbarSoloDesarrolladores::class));
        }
    }

    /**
     * Discover every app/Modules/{Core,Addons}/<Module>/ModuleServiceProvider.php
     * and register it. Each provider gates its own boot() via ModuleManagerService.
     *
     * Done in register() so that bindings + commands declared by module providers
     * are available before any boot() runs.
     */
    private function registerModuleProviders(): void
    {
        foreach (ModuleManagerService::instance()->discoverProviderClasses() as $providerClass) {
            if (class_exists($providerClass)) {
                $this->app->register($providerClass);
            }
        }
    }
}
