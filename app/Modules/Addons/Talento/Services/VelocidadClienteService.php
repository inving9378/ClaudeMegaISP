<?php

namespace App\Modules\Addons\Talento\Services;

use App\Models\ClientInternetService;
use App\Models\Task;
use App\Modules\Addons\Talento\Support\Velocidad\LectorTraficoCliente;
use App\Modules\Addons\Talento\Support\Velocidad\MikrotikLectorTrafico;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 30-nov-2026 (David e Irving): la velocidad del cliente medida en su MikroTik, no en el teléfono.
 *
 * Mientras la app genera tráfico (baja y sube de un servidor de pruebas por el WiFi del cliente), el servidor lee
 * una vez por segundo lo que pasa por la interfaz PPPoE del cliente en su router. Se guarda lo más alto que pasó
 * (bajada y subida) contra la velocidad de su plan. Si alguna queda por debajo del umbral (70 % por defecto), queda un
 * aviso para el supervisor; si una medición posterior sale bien, el aviso se da por corregido.
 */
class VelocidadClienteService
{
    public const CLAVE_UMBRAL = 'talento_velocidad_umbral_pct';
    public const UMBRAL_DEFECTO = 70;
    /** Segundos de lectura por fase; la app genera tráfico un poco más. */
    public const SEGUNDOS = 8;

    private const TABLA = 'talento_orden_velocidad';
    private const FASES = ['bajada', 'subida'];

    private ?LectorTraficoCliente $lector = null;

    private function lector(): LectorTraficoCliente
    {
        return $this->lector ??= app()->bound(LectorTraficoCliente::class)
            ? app(LectorTraficoCliente::class)
            : new MikrotikLectorTrafico();
    }

    public function umbral(): int
    {
        $v = DB::table('settings')->where('key', self::CLAVE_UMBRAL)->value('value');

        return is_numeric($v) ? max(1, min(100, (int) $v)) : self::UMBRAL_DEFECTO;
    }

    /** El servicio de internet de la orden: el que trae la orden o el del cliente con router (el activo primero). */
    public function servicioDe(Task $task): ?ClientInternetService
    {
        if ($task->client_service_id && ($s = ClientInternetService::with(['router', 'internet'])->find($task->client_service_id))) {
            return $s->router_id ? $s : null;
        }
        $clientId = $task->client_main_information_id
            ? DB::table('client_main_information')->where('id', $task->client_main_information_id)->value('client_id')
            : null;
        if (! $clientId) {
            return null;
        }

        return ClientInternetService::with(['router', 'internet'])->where('client_id', $clientId)->whereNotNull('router_id')
            ->orderByRaw("estado = 'Activo' DESC")->orderByDesc('id')->first();
    }

    /**
     * Mide una fase mientras la app genera tráfico.
     * @return array{success:bool, fase?:string, mbps?:float, plan_mbps?:?float, porcentaje?:?int, message?:string, status_code?:int}
     */
    public function medir(Task $task, string $fase, ?int $userId): array
    {
        if (! in_array($fase, self::FASES, true) || ! Schema::hasTable(self::TABLA)) {
            return ['success' => false, 'message' => 'Medición no disponible.', 'status_code' => 422];
        }
        $s = $this->servicioDe($task);
        if (! $s) {
            return ['success' => false, 'message' => 'La orden no tiene un servicio de internet con router: no hay qué medir.', 'status_code' => 422];
        }

        $enLinea = $this->lector()->enLinea($s);
        if ($enLinea === null) {
            return ['success' => false, 'message' => 'No se pudo conectar al MikroTik del cliente. Intenta en un momento.', 'status_code' => 503];
        }
        if ($enLinea === false) {
            $this->guardar($task, $s, $userId, $fase, [], false, 'El módem del cliente no estaba conectado (sin sesión PPPoE).');

            return ['success' => false, 'message' => 'El módem del cliente no está conectado a internet. Revisa que tenga servicio y vuelve a medir.', 'status_code' => 422];
        }

        try {
            $muestras = $this->lector()->muestras($s, $fase, self::SEGUNDOS);
        } catch (\Throwable $e) {
            Log::warning('[Velocidad] no se leyó el tráfico de la orden ' . $task->id . ': ' . $e->getMessage());

            return ['success' => false, 'message' => 'No se pudo leer el MikroTik del cliente. Intenta en un momento.', 'status_code' => 503];
        }
        if (! $muestras) {
            return ['success' => false, 'message' => 'El MikroTik no devolvió lecturas. Intenta otra vez.', 'status_code' => 503];
        }

        $fila = $this->guardar($task, $s, $userId, $fase, $muestras, true, null);
        $this->revisarAviso('task', $task->id, $userId);
        $pct = $fila['plan_bps'] ? (int) round($fila['pico_bps'] * 100 / $fila['plan_bps']) : null;

        return [
            'success' => true,
            'fase' => $fase,
            'mbps' => round($fila['pico_bps'] / 1_000_000, 1),
            'plan_mbps' => $fila['plan_bps'] ? round($fila['plan_bps'] / 1_000_000, 1) : null,
            'porcentaje' => $pct,
        ];
    }

    /** @return array{pico_bps:int, plan_bps:?int} */
    private function guardar(Task $task, ClientInternetService $s, ?int $userId, string $fase, array $muestras, bool $enLinea, ?string $motivo): array
    {
        $kbps = (int) ($fase === 'subida' ? ($s->internet->upload_speed ?? 0) : ($s->internet->download_speed ?? 0));
        $fila = [
            'origen' => 'task', 'orden_id' => $task->id, 'servicio_id' => $s->id, 'user_id' => $userId, 'fase' => $fase,
            'pico_bps' => $muestras ? max($muestras) : null,
            'promedio_bps' => $muestras ? (int) round(array_sum($muestras) / count($muestras)) : null,
            'plan_bps' => $kbps > 0 ? $kbps * 1000 : null,
            'muestras' => count($muestras), 'en_linea' => $enLinea, 'motivo' => $motivo, 'created_at' => now(),
        ];
        DB::table(self::TABLA)->insert($fila);

        return ['pico_bps' => (int) $fila['pico_bps'], 'plan_bps' => $fila['plan_bps']];
    }

    /**
     * Con la última bajada y la última subida: si alguna quedó por debajo del umbral, aviso al supervisor (uno por
     * orden, con el mensaje al día); si las dos están bien, el aviso abierto se da por corregido.
     */
    private function revisarAviso(string $origen, int $ordenId, ?int $userId): void
    {
        $r = $this->resumen($origen, $ordenId);
        if (! $r) {
            return;
        }
        $umbral = $this->umbral();
        $bajas = [];
        foreach (self::FASES as $f) {
            $pct = $r[$f]['porcentaje'] ?? null;
            if ($pct !== null && $pct < $umbral) {
                $bajas[] = ucfirst($f) . ' ' . $r[$f]['mbps'] . ' Mbps de ' . $r[$f]['plan_mbps'] . ' (' . $pct . ' %)';
            }
        }
        $abierta = DB::table('talento_evidencia_alertas')->where('origen', $origen)->where('orden_id', $ordenId)
            ->where('regla', 'velocidad')->where('estado', 'abierta')->first();

        if (! $bajas) {
            if ($abierta) {
                DB::table('talento_evidencia_alertas')->where('id', $abierta->id)
                    ->update(['estado' => 'corregida', 'resuelta_at' => now(), 'resuelta_por' => $userId, 'updated_at' => now()]);
            }

            return;
        }
        $mensaje = 'La velocidad medida en el MikroTik quedó por debajo del ' . $umbral . ' % del plan: ' . implode('; ', $bajas)
            . '. Puede ser el WiFi o el teléfono; revísala antes de validar.';
        if ($abierta) {
            DB::table('talento_evidencia_alertas')->where('id', $abierta->id)->update(['mensaje' => $mensaje, 'updated_at' => now()]);

            return;
        }
        // abrirAlerta no repite una ya autorizada o descartada; si la había, esta medición abre una nueva.
        $previa = DB::table('talento_evidencia_alertas')->where('origen', $origen)->where('orden_id', $ordenId)
            ->where('regla', 'velocidad')->exists();
        $datos = ['origen' => $origen, 'orden_id' => $ordenId, 'media_id' => null, 'regla' => 'velocidad', 'semaforo' => 'amarillo',
            'mensaje' => $mensaje, 'resultado' => json_encode($r), 'estado' => 'abierta', 'detectada_at' => now(),
            'created_at' => now(), 'updated_at' => now()];
        $previa
            ? DB::table('talento_evidencia_alertas')->insert($datos)
            : app(EvidenciaRevisionService::class)->abrirAlerta($origen, $ordenId, [
                'regla' => 'velocidad', 'semaforo' => 'amarillo', 'media_id' => null, 'mensaje' => $mensaje, 'resultado' => $r,
            ], $userId);
    }

    /**
     * La última bajada y la última subida medidas. null si nunca se midió.
     * @return array{bajada:?array, subida:?array, medida_at:string, umbral:int}|null
     */
    public function resumen(string $origen, int $ordenId): ?array
    {
        if (! Schema::hasTable(self::TABLA)) {
            return null;
        }
        $filas = DB::table(self::TABLA)->where('origen', $origen)->where('orden_id', $ordenId)->orderByDesc('id')->get();
        if ($filas->isEmpty()) {
            return null;
        }
        $fase = function (string $f) use ($filas) {
            $x = $filas->first(fn ($r) => $r->fase === $f);
            if (! $x) {
                return null;
            }
            $pico = $x->pico_bps !== null ? (int) $x->pico_bps : null;

            return [
                'mbps' => $pico !== null ? round($pico / 1_000_000, 1) : null,
                'plan_mbps' => $x->plan_bps ? round($x->plan_bps / 1_000_000, 1) : null,
                'porcentaje' => ($pico !== null && $x->plan_bps) ? (int) round($pico * 100 / $x->plan_bps) : null,
                'en_linea' => $x->en_linea === null ? null : (bool) $x->en_linea,
                'motivo' => $x->motivo,
                'medida_at' => (string) $x->created_at,
            ];
        };

        return [
            'bajada' => $fase('bajada'),
            'subida' => $fase('subida'),
            'medida_at' => (string) $filas->first()->created_at,
            'umbral' => $this->umbral(),
        ];
    }
}
