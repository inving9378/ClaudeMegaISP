<?php

namespace App\Modules\Addons\Payments\View\Composers;

use App\Modules\Addons\Payments\Models\ReconciliationTicket;
use Illuminate\Database\QueryException;
use Illuminate\View\View;

/**
 * Comparte con el listado de clientes el conteo de tickets de conciliación
 * abiertos, para el banner persistente que pidió Irving. Gateado por el
 * permiso reconciliation_view: quien no lo tiene ve el banner en 0 (oculto).
 *
 * Si la vista se renderiza antes de migrar (tabla inexistente) el conteo queda en 0. No se
 * pregunta antes con Schema::hasTable: esa consulta recorre information_schema en cada vista (#2069).
 */
class ReconciliationBannerComposer
{
    public function compose(View $view): void
    {
        $count = 0;

        $user = auth()->user();
        if ($user && $user->can('reconciliation_view')) {
            try {
                $count = ReconciliationTicket::open()->count();
            } catch (QueryException $e) {
                if ($e->getCode() !== '42S02') {
                    throw $e;
                }
            }
        }

        $view->with('openReconciliationCount', $count);
    }
}
