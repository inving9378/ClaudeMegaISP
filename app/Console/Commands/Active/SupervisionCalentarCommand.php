<?php

namespace App\Console\Commands\Active;

use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Console\Command;

class SupervisionCalentarCommand extends Command
{
    protected $signature = 'supervision:calentar';
    protected $description = 'Pre-calienta la caché de alcance de supervisión (por checkout con CACHE_DRIVER=file)';

    public function handle(AlcanceSupervisionService $svc): int
    {
        $svc->invalidar();
        $this->info('Supervisores calentados: ' . $svc->calentar());
        return self::SUCCESS;
    }
}
