<?php

namespace App\Modules\Addons\WarRoom\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addons\WarRoom\Models\KpiSnapshot;
use Illuminate\Http\JsonResponse;

/**
 * Histórico de la métrica principal de cada vista, leído de los snapshots ya guardados por
 * `warroom:refresh` (item #3886). Solo lectura: si hay menos de 6 períodos, devuelve los que haya.
 */
class KpiHistorialController extends Controller
{
    public const MESES = 6;

    /** Ruta (notación de puntos dentro del array de la vista) del valor principal de cada vista. */
    public const VALOR_PRINCIPAL = [
        'resumen'     => ['ingresos.current', 'Ingresos'],
        'finanzas'    => ['mrr.current', 'MRR'],
        'operaciones' => ['tickets.current', 'Tickets del mes'],
        'ventas'      => ['clientes_nuevos.current', 'Clientes nuevos'],
        'red'         => ['clientes_activos', 'Clientes activos'],
        'marketing'   => ['mensajes_enviados.current', 'Publicaciones'],
        'talento'     => ['active_colaboradores', 'Colaboradores activos'],
    ];

    public function show(string $view): JsonResponse
    {
        [$ruta, $etiqueta] = self::VALOR_PRINCIPAL[$view];

        $puntos = KpiSnapshot::orderByDesc('period')->limit(self::MESES)->get()
            ->sortBy('period')
            ->map(function (KpiSnapshot $s) use ($view, $ruta) {
                $valor = data_get($s->kpis[$view] ?? [], $ruta);

                return ['period' => $s->period, 'valor' => is_numeric($valor) ? $valor + 0 : null];
            })
            ->values();

        return response()->json(['view' => $view, 'metrica' => $etiqueta, 'puntos' => $puntos]);
    }
}
