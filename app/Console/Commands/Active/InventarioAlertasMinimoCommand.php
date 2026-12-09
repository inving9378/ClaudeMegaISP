<?php

namespace App\Console\Commands\Active;

use App\Modules\Addons\Inventario\Services\StockMinimoService;
use Illuminate\Console\Command;

/** #2486 — avisa en la campana a los responsables de almacén cuando un artículo cae bajo mínimo. */
class InventarioAlertasMinimoCommand extends Command
{
    protected $signature = 'inventario:alertas-minimo';
    protected $description = 'Avisa (campana) de artículos bajo mínimo por almacén; una vez hasta que se reabastezcan';

    public function handle(StockMinimoService $svc): int
    {
        if (! StockMinimoService::activo()) {
            $this->info('Alertas de mínimo apagadas.');

            return self::SUCCESS;
        }
        $this->info('Avisos enviados: ' . $svc->revisarYAvisar());

        return self::SUCCESS;
    }
}
