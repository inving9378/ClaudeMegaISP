<?php

namespace App\Modules\Addons\IA;

use App\Models\Internet;
use App\Modules\Addons\IA\Services\Conocimiento\Lectores\LectorPlanes;
use App\Modules\BaseModuleServiceProvider;
use Illuminate\Support\Facades\Cache;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected string $moduleSlug = 'addon-ia';
    protected string $moduleType = 'addon';
    protected ?string $viewNamespace = 'addon-ia';

    public function register(): void
    {
        parent::register();

        // Catálogo de puntos de uso de IA asignables por módulo → config('ia_modulos')
        $this->mergeConfigFrom(__DIR__ . '/config/modulos.php', 'ia_modulos');

        // IA padre, hijas de fábrica y capacidades → config('ia_hijas')
        $this->mergeConfigFrom(__DIR__ . '/config/hijas.php', 'ia_hijas');
    }

    public function boot(): void
    {
        parent::boot();

        // Los planes que leen las IAs (módulo Planes de la base) se recuerdan 5 min: al cambiar un
        // plan (precio, «A la venta»), lo ven desde su siguiente mensaje.
        Internet::saved(fn () => Cache::forget(LectorPlanes::CACHE));
        Internet::deleted(fn () => Cache::forget(LectorPlanes::CACHE));
    }
}
