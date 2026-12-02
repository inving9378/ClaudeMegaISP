<?php

namespace App\Modules\Addons\Talento\Support\Velocidad;

use App\Models\ClientInternetService;

/**
 * 30-nov-2026: lo que pasa por la línea de un cliente, leído de su MikroTik. Interfaz para poder simularla en las
 * pruebas; la de verdad es MikrotikLectorTrafico.
 */
interface LectorTraficoCliente
{
    /** ¿El PPPoE del cliente está conectado? null si no se pudo preguntar al router. */
    public function enLinea(ClientInternetService $servicio): ?bool;

    /**
     * Una lectura por segundo durante $segundos: bits por segundo hacia el cliente (bajada) o desde él (subida).
     * @return int[]
     * @throws \RuntimeException si no se puede leer
     */
    public function muestras(ClientInternetService $servicio, string $fase, int $segundos): array;
}
