<?php

namespace App\Modules\Addons\IA\Services\Conocimiento\Lectores;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Módulo Tickets: los reportes abiertos del cliente con el que habla la IA (el cliente del ticket
 * es `customer_lead`). Antes Soporte decía siempre «Tickets abiertos: 0»: buscaba una columna
 * `status` que la tabla no tiene.
 */
class LectorTickets implements LectorModulo
{
    /** Estados en los que el ticket sigue abierto (MisTicketsService::ESTADOS sin los cerrados). */
    public const ABIERTOS = ['Nuevo', 'Trabajo en curso', 'Esperando al cliente', 'Esperando al agente'];

    public function titulo(): string
    {
        return 'Reportes (tickets) del cliente';
    }

    public function descripcion(): string
    {
        return 'Solo del cliente con el que habla: sus reportes abiertos, con asunto, estado y fecha.';
    }

    public function leer(array $contexto): ?string
    {
        $id = (int) ($contexto['cliente_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }

        $base = DB::table('tickets')->where('customer_lead', $id)->whereIn('estado', self::ABIERTOS)
            ->where(fn ($q) => $q->whereNull('hidden')->orWhere('hidden', false));
        $total = (clone $base)->count();
        if ($total === 0) {
            return 'No tiene reportes abiertos.';
        }

        $lineas = ["Tiene {$total} " . ($total === 1 ? 'reporte abierto' : 'reportes abiertos') . ':'];
        foreach ((clone $base)->orderByDesc('created_at')->limit(3)->get(['topic', 'estado', 'created_at']) as $t) {
            $desde = $t->created_at ? Carbon::parse($t->created_at)->format('d/m/Y') : null;
            $lineas[] = '- «' . trim((string) $t->topic) . '»: ' . mb_strtolower((string) $t->estado) . ($desde ? ", desde el {$desde}" : '');
        }

        return implode("\n", $lineas);
    }
}
