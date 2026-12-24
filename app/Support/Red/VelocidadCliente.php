<?php

namespace App\Support\Red;

use App\Models\ClientInternetService;
use App\Modules\Addons\Talento\Support\Velocidad\LectorTraficoCliente;
use App\Modules\Addons\Talento\Support\Velocidad\MikrotikLectorTrafico;
use Illuminate\Support\Facades\Log;

/**
 * 16-dic-2026 (pedido de Irving, David): la velocidad de un cliente donde se ve su línea — el detalle de la ONU en la
 * OLT y el cliente en su caja del Mapa de Red.
 *
 * - La de su plan, en Mbps (bajada y subida; el plan la guarda en kbps).
 * - Con «Medir ahora», lo que pasa por su PPPoE en ese momento, leído de su MikroTik una vez por segundo: lo que el
 *   router le manda es su bajada; lo que recibe de él, su subida. No genera tráfico: es lo que el cliente está usando.
 *
 * Solo consultas al router (el candado de solo lectura las deja pasar). Es la misma lectura que la orden de Talento
 * (VelocidadClienteService), que ahí sí genera tráfico desde la app para medir el máximo.
 */
final class VelocidadCliente
{
    /** Segundos de lectura por sentido (bajada y luego subida). */
    public const SEGUNDOS_POR_SENTIDO = 4;

    /** El servicio de internet del cliente con router: el activo primero, el más nuevo después. */
    public function servicioDeCliente(int $clientId): ?ClientInternetService
    {
        if ($clientId <= 0) {
            return null;
        }

        return ClientInternetService::with(['router', 'internet'])->where('client_id', $clientId)->whereNotNull('router_id')
            ->orderByRaw("estado = 'Activo' DESC")->orderByDesc('id')->first();
    }

    /** kbps del plan → Mbps con un decimal; null si no hay dato. */
    public static function mbps($kbps): ?float
    {
        $k = (int) $kbps;

        return $k > 0 ? round($k / 1000, 1) : null;
    }

    /** @return array{nombre:?string, bajada_mbps:?float, subida_mbps:?float}|null */
    public function plan(?ClientInternetService $s): ?array
    {
        if (! $s || ! $s->internet) {
            return null;
        }

        return [
            'nombre' => $s->internet->title,
            'bajada_mbps' => self::mbps($s->internet->download_speed),
            'subida_mbps' => self::mbps($s->internet->upload_speed),
        ];
    }

    /** Lo que se muestra sin preguntarle al router. */
    public function resumen(int $clientId): array
    {
        $s = $this->servicioDeCliente($clientId);

        return [
            'success' => true,
            'tiene_linea' => (bool) $s,
            'estado' => $s?->estado,
            'plan' => $this->plan($s),
        ];
    }

    /**
     * Lee en su MikroTik lo que pasa ahora por la línea del cliente.
     * @return array{success:bool, en_linea?:bool, plan?:?array, bajada?:array, subida?:array, medida_at?:string, message?:string, status_code?:int}
     */
    public function enVivo(int $clientId): array
    {
        $s = $this->servicioDeCliente($clientId);
        if (! $s) {
            return ['success' => false, 'message' => 'El cliente no tiene un servicio de internet con router: no hay qué medir.', 'status_code' => 422];
        }
        $plan = $this->plan($s);
        $lector = $this->lector();

        $enLinea = $lector->enLinea($s);
        if ($enLinea === null) {
            return ['success' => false, 'message' => 'No se pudo conectar al MikroTik del cliente. Intenta en un momento.', 'status_code' => 503];
        }
        if ($enLinea === false) {
            return ['success' => true, 'en_linea' => false, 'plan' => $plan, 'medida_at' => now()->toIso8601String(),
                'message' => 'El módem del cliente no está conectado a internet (sin sesión PPPoE).'];
        }

        try {
            $bajada = $lector->muestras($s, 'bajada', self::SEGUNDOS_POR_SENTIDO);
            $subida = $lector->muestras($s, 'subida', self::SEGUNDOS_POR_SENTIDO);
        } catch (\Throwable $e) {
            Log::warning('[VelocidadCliente] no se leyó el tráfico del cliente ' . $clientId . ': ' . $e->getMessage());

            return ['success' => false, 'message' => 'No se pudo leer el MikroTik del cliente. Intenta en un momento.', 'status_code' => 503];
        }
        if (! $bajada && ! $subida) {
            return ['success' => false, 'message' => 'El MikroTik no devolvió lecturas. Intenta otra vez.', 'status_code' => 503];
        }

        return [
            'success' => true,
            'en_linea' => true,
            'plan' => $plan,
            'bajada' => $this->sentido($bajada, $plan['bajada_mbps'] ?? null),
            'subida' => $this->sentido($subida, $plan['subida_mbps'] ?? null),
            'medida_at' => now()->toIso8601String(),
        ];
    }

    /** @param int[] $bps @return array{mbps:float, pico_mbps:float, porcentaje:?int} */
    private function sentido(array $bps, ?float $planMbps): array
    {
        $pico = $bps ? max($bps) / 1_000_000 : 0.0;
        $promedio = $bps ? array_sum($bps) / count($bps) / 1_000_000 : 0.0;

        return [
            'mbps' => round($promedio, 1),
            'pico_mbps' => round($pico, 1),
            'porcentaje' => $planMbps ? (int) round($pico * 100 / $planMbps) : null,
        ];
    }

    private function lector(): LectorTraficoCliente
    {
        return app()->bound(LectorTraficoCliente::class) ? app(LectorTraficoCliente::class) : new MikrotikLectorTrafico();
    }
}
