<?php

namespace App\Modules\Addons\Tickets\Services;

use App\Models\Ticket;

/**
 * UNI-T N3.2 (#2191): «Mis tickets», los asignados al usuario o creados por él (`reporter_id`; la tabla
 * no tiene `created_by`). En los tickets del portal de clientes `reporter_id` no es un usuario, y
 * `customer_lead` es el cliente: ninguno de los dos cuenta como propio. Los reciclados quedan fuera.
 */
class MisTicketsService
{
    public const ESTADOS = ['Nuevo', 'Trabajo en curso', 'Resuelto', 'Esperando al cliente', 'Esperando al agente', 'Cerrado'];

    /** @param array{estado?: ?string, desde?: ?string, hasta?: ?string} $filtros fechas sobre created_at */
    public function listar(int $userId, array $filtros, int $perPage, int $page): array
    {
        $query = Ticket::query()
            ->where(fn ($q) => $q->where('assigned_to', $userId)
                ->orWhere(fn ($q) => $q->where('reporter_id', $userId)
                    ->where(fn ($q) => $q->whereNull('reporter_type')->orWhere('reporter_type', '!=', 'portal_client'))))
            ->whereIn('estado', self::ESTADOS);
        if (! empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }
        if (! empty($filtros['desde'])) {
            $query->whereDate('created_at', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $query->whereDate('created_at', '<=', $filtros['hasta']);
        }

        $pagina = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        $data = collect($pagina->items())->map(function (Ticket $t) use ($userId) {
            // El accessor de created_at devuelve texto para la vista; aquí va la fecha de la columna.
            $creado = (string) $t->getRawOriginal('created_at');

            return [
                'id'        => $t->id,
                'titulo'    => $t->topic,
                'estado'    => $t->estado,
                'prioridad' => $t->priority === null ? null : (int) $t->priority,
                'tipo'      => $t->type,
                'fecha'     => $creado ? substr($creado, 0, 10) : null,
                'hora'      => $creado ? substr($creado, 11, 5) : null,
                'asignado'  => (int) $t->assigned_to === $userId,
            ];
        })->values();

        return [
            'data'         => $data,
            'current_page' => $pagina->currentPage(),
            'last_page'    => $pagina->lastPage(),
            'total'        => $pagina->total(),
        ];
    }
}
