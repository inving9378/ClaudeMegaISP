<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedPuerto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * #3072 — lectura automática periódica de potencia por caja. Reutiliza PotenciaCapturaService::capturar (#3025:
 * enfriamiento + candado por caja vía PotenciaCajaService). Guarda una captura tipo 'automatica'; sin dato → motivo.
 * No genera alertas ni mensajes: solo inserta filas.
 */
class PotenciaAutoService
{
    public function __construct(private PotenciaCapturaService $capturas)
    {
    }

    public function cfg(string $k, $d = null)
    {
        return config("mapared.potencia_auto.$k", $d);
    }

    public function habilitado(): bool
    {
        return (bool) $this->cfg('habilitado', false);
    }

    public function intervaloDias(): int
    {
        return max(7, min(180, (int) $this->cfg('intervalo_dias', 30)));
    }

    /** @return int[] cajas de servicio (con puertos de salida) */
    public function cajas(): array
    {
        return MapaRedPuerto::query()->where('puertable_type', MapaRedLayer::class)
            ->where('rol', MapaRedPuerto::ROL_NAP_SALIDA)
            ->distinct()->orderBy('puertable_id')->pluck('puertable_id')->map(fn ($i) => (int) $i)->all();
    }

    public function vencida(int $layerId): bool
    {
        $ult = DB::table('mapared_potencia_capturas')->where('layer_id', $layerId)->where('origen', 'automatica')->max('capturada_at');

        return ! $ult || now()->diffInDays($ult, true) >= $this->intervaloDias();
    }

    /** ¿Estamos dentro de la ventana nocturna configurada? */
    public function enVentana(): bool
    {
        $i = $this->cfg('hora_inicio', '01:00');
        $f = $this->cfg('hora_fin', '05:00');
        $h = now()->format('H:i');

        return $i <= $f ? ($h >= $i && $h < $f) : ($h >= $i || $h < $f);
    }

    /**
     * @param int[]|null $cajas  null = todas
     * @param bool $manual       corrida manual: ignora bandera, intervalo y ventana
     */
    public function correr(?array $cajas = null, bool $manual = false, ?callable $dormir = null, ?callable $log = null): array
    {
        $dormir ??= fn (int $s) => sleep($s);
        $log ??= fn ($m) => null;
        $t0 = microtime(true);
        $r = ['cajas_total' => 0, 'leidas' => 0, 'sin_dato' => 0, 'con_error' => 0, 'omitidas' => 0, 'nota' => null];
        $lista = $cajas ?? $this->cajas();
        $r['cajas_total'] = count($lista);
        $lote = max(1, (int) $this->cfg('lote', 5));
        $tope = max(1, (int) $this->cfg('tope_cajas_por_minuto', 5));
        $enLote = 0;
        $enMinuto = 0;
        $minutoDesde = microtime(true);

        foreach ($lista as $id) {
            if (! $manual && ! $this->enVentana()) {
                $r['nota'] = 'fuera de la ventana nocturna; el resto queda para la siguiente corrida';
                $r['omitidas'] += 0;
                break;
            }
            if (! $manual && ! $this->vencida($id)) {
                $r['omitidas']++;
                continue;
            }
            if ($enMinuto >= $tope) {
                $resta = 60 - (int) (microtime(true) - $minutoDesde);
                if ($resta > 0) {
                    $dormir($resta);
                }
                $enMinuto = 0;
                $minutoDesde = microtime(true);
            }
            $res = $this->leerCaja($id, $dormir);
            $r[$res]++;
            $log("caja {$id}: {$res}");
            $enMinuto++;
            if (++$enLote >= $lote) {
                $enLote = 0;
                $dormir(max(0, (int) $this->cfg('pausa_lote_seg', 60)));
            }
        }

        $r['segundos'] = (int) round(microtime(true) - $t0);
        $r['id'] = DB::table('mapared_potencia_auto_corridas')->insertGetId([
            'inicio_at' => now()->subSeconds($r['segundos']), 'fin_at' => now(),
            'cajas_total' => $r['cajas_total'], 'leidas' => $r['leidas'], 'sin_dato' => $r['sin_dato'],
            'con_error' => $r['con_error'], 'omitidas' => $r['omitidas'], 'segundos' => $r['segundos'],
            'manual' => $manual, 'nota' => $r['nota'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        Log::info('[PotenciaAuto] corrida', $r);

        return $r;
    }

    /** @return string leidas|sin_dato|con_error */
    private function leerCaja(int $id, callable $dormir): string
    {
        $espera = max(1, (int) $this->cfg('espera_inicial_seg', 5));
        $intentos = max(1, (int) $this->cfg('reintentos', 3));
        $ultimo = null;
        for ($i = 1; $i <= $intentos; $i++) {
            try {
                $res = $this->capturas->capturar($id, 'automatica', null, 'automatica');

                return ($res['sin_dato'] ?? false) ? 'sin_dato' : 'leidas';
            } catch (\Throwable $e) {
                $ultimo = $e->getMessage();
                if ($i < $intentos) {
                    $dormir($espera);
                    $espera *= 2;
                }
            }
        }
        Log::warning('[PotenciaAuto] sin lectura', ['layer_id' => $id, 'error' => $ultimo]);
        $this->capturas->registrarSinDato($id, 'automatica', 'error_lectura');

        return 'con_error';
    }
}
