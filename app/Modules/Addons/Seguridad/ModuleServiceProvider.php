<?php

namespace App\Modules\Addons\Seguridad;

use App\Modules\Addons\Seguridad\Console\RecolectarCommand;
use App\Modules\BaseModuleServiceProvider;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-seguridad';
    protected string $moduleType = 'addon';
    protected ?string $viewNamespace = 'addon-seguridad';

    public function boot(): void
    {
        parent::boot();

        // Sin depender de que el módulo esté activo: el temporizador de systemd lo llama cada
        // minuto y, si el módulo se desactivó, el comando lo dice y sale sin hacer nada.
        if ($this->app->runningInConsole()) {
            $this->commands([RecolectarCommand::class]);
        }
    }
}
