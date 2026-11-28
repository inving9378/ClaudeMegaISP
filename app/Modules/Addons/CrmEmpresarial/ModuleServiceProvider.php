<?php

namespace App\Modules\Addons\CrmEmpresarial;

use App\Modules\Addons\CrmEmpresarial\Observers\CrmMainInformationObserver;
use App\Modules\BaseModuleServiceProvider;
use App\Modules\Core\CRM\Models\CrmMainInformation;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-crm-empresarial';
    protected string $moduleType = 'addon';
    protected ?string $viewNamespace = 'addon-crm-empresarial';

    public function boot(): void
    {
        parent::boot();
        if (! $this->moduleIsActive()) {
            return;
        }
        CrmMainInformation::observe(CrmMainInformationObserver::class);
        \Illuminate\Support\Facades\Event::listen(
            \App\Modules\Addons\FirmaElectronica\Events\FirmaSolicitudCompletada::class,
            fn ($e) => app(Services\CrmFirmaService::class)->aplicarResultado($e->solicitudId)
        );
        if ($this->app->runningInConsole()) {
            $this->commands([\App\Modules\Addons\CrmEmpresarial\Console\AvisosComercialesCommand::class]);
        }
    }
}
