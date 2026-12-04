<?php

namespace App\Modules\Addons\VoIP;

use App\Modules\Addons\VoIP\Console\BotVozEscucharCommand;
use App\Modules\Addons\VoIP\Console\BotVozProbarCommand;
use App\Modules\Addons\VoIP\Console\ImportarQueueLogCommand;
use App\Modules\Addons\VoIP\Console\PurgarGrabacionesCommand;
use App\Modules\Addons\VoIP\Console\ReconciliarCommand;
use App\Modules\Addons\VoIP\Console\ReconciliarEstadosCommand;
use App\Modules\Addons\VoIP\Services\AsteriskProvisioningService;
use App\Modules\BaseModuleServiceProvider;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-voip';
    protected string $moduleType = 'addon';
    protected ?string $viewNamespace = 'addon-voip';

    public function register(): void
    {
        parent::register();

        $this->app->singleton(AsteriskProvisioningService::class);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([
                ReconciliarCommand::class,
                ReconciliarEstadosCommand::class,
                \App\Modules\Addons\VoIP\Console\ProvisionarAsteriskCommand::class,
                PurgarGrabacionesCommand::class,
                \App\Modules\Addons\VoIP\Console\ComprimirGrabacionesCommand::class,
                ImportarQueueLogCommand::class,
                BotVozProbarCommand::class,
                BotVozEscucharCommand::class,
                \App\Modules\Addons\VoIP\Console\GenerarConfigAsteriskCommand::class,
                \App\Modules\Addons\VoIP\Console\SincronizarAsteriskCommand::class,
                \App\Modules\Addons\VoIP\Console\AplicarPendientesCommand::class,
                \App\Modules\Addons\VoIP\Console\IpsConfiablesCommand::class,
            ]);
        }
    }
}
