<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Jobs\CapturarPotenciaCajaJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #3025 (fase 3 de #3019/#3004) — capturas «antes/después» de la potencia de una caja.
 * La lectura en vivo corre en cola (CapturarPotenciaCajaJob) y pasa por PotenciaCajaService::calcular, que ya trae el
 * enfriamiento de 2 min y el candado por caja (#3023). Se guarda en las tablas de #3024.
 */
class PotenciaCapturaService
{
    public const TIPOS = ['antes', 'despues'];

    private function claveEstado(string $token): string
    {
        return "mapared:potencia-captura:{$token}";
    }

    /** Encola la captura y devuelve el token para consultar su estado. */
    public function encolar(int $layerId, string $tipo, ?int $userId): string
    {
        $token = (string) Str::uuid();
        Cache::put($this->claveEstado($token), ['estado' => 'en_cola', 'layer_id' => $layerId], 3600);
        CapturarPotenciaCajaJob::dispatch($layerId, $tipo, $userId, $token);

        return $token;
    }

    public function estado(string $token): array
    {
        return Cache::get($this->claveEstado($token)) ?? ['estado' => 'desconocido'];
    }

    public function marcar(string $token, array $estado): void
    {
        Cache::put($this->claveEstado($token), $estado, 3600);
    }

    /** Lee la caja (en vivo si el enfriamiento lo permite) y guarda la foto. Devuelve el id de la captura. */
    public function capturar(int $layerId, string $tipo, ?int $userId): array
    {
        $r = app(PotenciaCajaService::class)->calcular($layerId, true);
        $filas = $r['clientes'] ?? [];
        $ahora = now();

        $capturaId = DB::transaction(function () use ($layerId, $tipo, $userId, $filas, $ahora) {
            $id = DB::table('mapared_potencia_capturas')->insertGetId([
                'layer_id' => $layerId, 'user_id' => $userId, 'tipo' => $tipo,
                'capturada_at' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            foreach ($filas as $f) {
                DB::table('mapared_potencia_captura_lecturas')->insert([
                    'captura_id' => $id, 'puerto_id' => $f['port_id'] ?? null, 'client_id' => $f['client_id'] ?? null,
                    'onu_id' => $f['onu_id'] ?? null, 'rx_dbm' => $f['actual_dbm'] ?? null, 'tx_dbm' => $f['tx_dbm'] ?? null,
                    'estado_onu' => $f['estado_onu'] ?? null, 'leida_at' => $f['leida_at'] ?? null,
                    'en_vivo' => (bool) ($f['en_vivo'] ?? false), 'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }

            return $id;
        });

        return ['captura_id' => $capturaId, 'lecturas' => count($filas), 'en_vivo' => collect($filas)->contains('en_vivo', true)];
    }

    /** Últimas capturas de la caja con sus lecturas. */
    public function listar(int $layerId, int $limite = 10): array
    {
        $capturas = DB::table('mapared_potencia_capturas')->where('layer_id', $layerId)
            ->orderByDesc('capturada_at')->orderByDesc('id')->limit($limite)->get();
        $lecturas = DB::table('mapared_potencia_captura_lecturas')->whereIn('captura_id', $capturas->pluck('id'))->get()->groupBy('captura_id');

        return $capturas->map(fn ($c) => [
            'id' => $c->id, 'tipo' => $c->tipo, 'user_id' => $c->user_id, 'capturada_at' => $c->capturada_at,
            'lecturas' => ($lecturas[$c->id] ?? collect())->values(),
        ])->all();
    }
}
