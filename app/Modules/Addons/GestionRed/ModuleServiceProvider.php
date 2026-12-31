<?php

namespace App\Modules\Addons\GestionRed;

use App\Modules\BaseModuleServiceProvider;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-gestion-red';
    protected string $moduleType = 'addon';
    protected ?string $viewNamespace = 'addon-gestion-red';

    public function register(): void
    {
        parent::register();

        $this->app->bind(
            \App\Modules\Addons\GestionRed\Olt\Contratos\ConectorOlt::class,
            fn ($app) => $app->make(config('olts.conector'))
        );
    }
}
