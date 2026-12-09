<?php

namespace App\Console\Commands\Active;

use App\Modules\Addons\Inventario\Services\EntregaColaboradorService;
use Illuminate\Console\Command;

/**
 * #2537 — Libera las entregas a colaborador que pasaron su plazo sin confirmar y avisa (campana) al responsable
 * del almacén de los préstamos con regreso vencido. No hace nada si la clave inventario.entregas_colaborador está apagada.
 */
class InventarioEntregasVencerCommand extends Command
{
    protected $signature = 'inventario:entregas-vencer';
    protected $description = 'Vence entregas a colaborador sin confirmar (libera lo apartado) y avisa préstamos vencidos';

    public function handle(EntregaColaboradorService $svc): int
    {
        if (! EntregaColaboradorService::activo()) {
            $this->info('Entrega a colaborador apagada.');

            return self::SUCCESS;
        }
        $this->info('Entregas vencidas: ' . $svc->vencerPendientes());
        $this->info('Avisos de préstamo vencido: ' . $svc->avisarPrestamosVencidos());

        return self::SUCCESS;
    }
}
