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
    public function capturar(int $layerId, string $tipo, ?int $userId, string $origen = 'manual'): array
    {
        $r = app(PotenciaCajaService::class)->calcular($layerId, true);
        $filas = $r['clientes'] ?? [];
        $ahora = now();
        $resumen = $this->resumen($layerId);

        // #3072 — una captura automática sin ninguna lectura de Rx se guarda con su motivo (nunca se omite en silencio).
        $conRx = collect($filas)->contains(fn ($f) => ($f['actual_dbm'] ?? null) !== null);
        $motivo = null;
        if ($origen === 'automatica' && ! $conRx) {
            $motivo = $filas ? 'sin_lectura_onu' : 'sin_clientes';
        }

        $capturaId = DB::transaction(function () use ($layerId, $tipo, $userId, $filas, $ahora, $origen, $motivo, $resumen) {
            $id = DB::table('mapared_potencia_capturas')->insertGetId([
                'layer_id' => $layerId, 'user_id' => $userId, 'tipo' => $tipo,
                'origen' => $origen, 'motivo_sin_dato' => $motivo,
                'capturada_at' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
            ] + $resumen);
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

        return ['captura_id' => $capturaId, 'sin_dato' => $motivo !== null, 'lecturas' => count($filas), 'en_vivo' => collect($filas)->contains('en_vivo', true)];
    }

    /** #3072 — registra una captura automática vacía con su motivo (la OLT no respondió tras los reintentos). */
    public function registrarSinDato(int $layerId, string $tipo, string $motivo): int
    {
        return DB::table('mapared_potencia_capturas')->insertGetId([
            'layer_id' => $layerId, 'user_id' => null, 'tipo' => $tipo, 'origen' => 'automatica', 'motivo_sin_dato' => $motivo,
            'capturada_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** #3073 — salida del splitter, esperada, diferencia y semáforo (mismo cálculo de la barra de la caja). */
    private function resumen(int $layerId): array
    {
        try {
            $c = app(PotenciaCajaCalculoService::class)->calcular($layerId);
        } catch (\Throwable $e) {
            return [];
        }

        return [
            'salida_dbm' => $c['real_dbm'] ?? null, 'esperada_dbm' => $c['esperada_dbm'] ?? null,
            'diferencia_db' => $c['diferencia_db'] ?? null, 'semaforo' => $c['semaforo'] ?? null,
        ];
    }

    /**
     * #3073 — capturas de la caja como tarjetas de Evidencias (misma tabla de #3025, sin duplicar). Cada «después»
     * lleva su comparación contra el «antes» más reciente anterior.
     */
    public function tarjetas(int $layerId, int $limite = 50): array
    {
        $filas = DB::table('mapared_potencia_capturas as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.layer_id', $layerId)->whereIn('c.tipo', self::TIPOS) // sin las automáticas de #3072
            ->orderByDesc('c.capturada_at')->orderByDesc('c.id')->limit($limite)
            ->get(['c.id', 'c.tipo', 'c.capturada_at', 'c.salida_dbm', 'c.esperada_dbm', 'c.diferencia_db', 'c.semaforo', 'u.name as autor']);

        return $filas->map(function ($c) use ($layerId) {
            $mejora = null;
            if ($c->tipo === 'despues' && $c->salida_dbm !== null) {
                $antes = DB::table('mapared_potencia_capturas')->where('layer_id', $layerId)->where('tipo', 'antes')
                    ->whereNotNull('salida_dbm')
                    ->where(fn ($q) => $q->where('capturada_at', '<', $c->capturada_at)->orWhere(fn ($q2) => $q2->where('capturada_at', $c->capturada_at)->where('id', '<', $c->id)))
                    ->orderByDesc('capturada_at')->orderByDesc('id')->first();
                if ($antes) {
                    $mejora = round((float) $c->salida_dbm - (float) $antes->salida_dbm, 2);
                }
            }

            return [
                'id' => $c->id, 'es_lectura' => true, 'tipo_evidencia' => $c->tipo, 'fecha' => $c->capturada_at, 'autor' => $c->autor,
                'salida_dbm' => $c->salida_dbm !== null ? (float) $c->salida_dbm : null,
                'diferencia_db' => $c->diferencia_db !== null ? (float) $c->diferencia_db : null,
                'semaforo' => $c->semaforo, 'cambio_vs_antes_db' => $mejora,
            ];
        })->all();
    }

    /** Últimas capturas de la caja con sus lecturas. */
    public function listar(int $layerId, int $limite = 10): array
    {
        $capturas = DB::table('mapared_potencia_capturas')->where('layer_id', $layerId)
            ->orderByDesc('capturada_at')->orderByDesc('id')->limit($limite)->get();
        $lecturas = DB::table('mapared_potencia_captura_lecturas')->whereIn('captura_id', $capturas->pluck('id'))->get()->groupBy('captura_id');

        return $capturas->map(fn ($c) => [
            'id' => $c->id, 'tipo' => $c->tipo, 'origen' => $c->origen ?? 'manual', 'motivo_sin_dato' => $c->motivo_sin_dato ?? null, 'user_id' => $c->user_id, 'capturada_at' => $c->capturada_at,
            'lecturas' => ($lecturas[$c->id] ?? collect())->values(),
        ])->all();
    }

    /**
     * #3074 — serie mensual de lo ya capturado (no consulta la OLT): por mes, promedio/mínima/máxima de Rx
     * y el promedio de cada cliente. Un cliente con varios puertos cuenta una vez por captura.
     */
    public function mensual(int $layerId, int $meses = 24): array
    {
        $filas = DB::table('mapared_potencia_capturas as c')
            ->join('mapared_potencia_captura_lecturas as l', 'l.captura_id', '=', 'c.id')
            ->leftJoin('client_main_information as m', 'm.id', '=', 'l.client_id')
            ->where('c.layer_id', $layerId)->whereNotNull('l.rx_dbm')->whereNotNull('l.client_id')
            ->where('c.capturada_at', '>=', now()->startOfMonth()->subMonthsNoOverflow($meses - 1))
            ->orderBy('c.capturada_at')
            ->get(['c.id as captura_id', 'c.capturada_at', 'l.client_id', 'm.client_id as numero', 'l.rx_dbm'])
            ->unique(fn ($f) => $f->captura_id.'-'.$f->client_id);

        $resumir = fn ($g) => [
            'promedio' => round($g->avg(fn ($f) => (float) $f->rx_dbm), 2),
            'minima' => round($g->min(fn ($f) => (float) $f->rx_dbm), 2),
            'maxima' => round($g->max(fn ($f) => (float) $f->rx_dbm), 2),
        ];
        $mes = fn ($f) => substr((string) $f->capturada_at, 0, 7);

        return [
            'caja_id' => $layerId,
            'meses' => $filas->groupBy($mes)
                ->map(fn ($g, $k) => ['mes' => $k, 'lecturas' => $g->count()] + $resumir($g))->values()->all(),
            'clientes' => $filas->groupBy('client_id')->map(fn ($g, $id) => [
                'client_id' => (int) $id,
                'numero' => $g->first()->numero,
                'meses' => $g->groupBy($mes)->map(fn ($m, $k) => ['mes' => $k, 'promedio' => $resumir($m)['promedio']])->values()->all(),
            ])->sortBy('numero')->values()->all(),
        ];
    }

    /**
     * #3026 — comparativa por cliente entre la última captura «antes» y la última «después» de la caja.
     * Solo lectura: junta las dos fotos por cliente y calcula la diferencia de Rx (después − antes, dBm).
     */
    public function comparar(int $layerId): array
    {
        $ultima = fn (string $tipo) => DB::table('mapared_potencia_capturas')->where('layer_id', $layerId)
            ->where('tipo', $tipo)->orderByDesc('capturada_at')->orderByDesc('id')->first();
        $antes = $ultima('antes');
        $despues = $ultima('despues');

        $lecturas = fn ($c) => $c
            ? DB::table('mapared_potencia_captura_lecturas')->where('captura_id', $c->id)->get()
                ->keyBy(fn ($l) => $l->client_id ?? ('p' . $l->puerto_id))
            : collect();
        $a = $lecturas($antes);
        $d = $lecturas($despues);

        // Número de cliente visible (el mismo que muestra la gráfica mensual), no el id interno.
        $numeros = DB::table('client_main_information')->whereIn('id', $a->pluck('client_id')->merge($d->pluck('client_id'))->filter())
            ->pluck('client_id', 'id');

        $filas = $a->keys()->merge($d->keys())->unique()->map(function ($k) use ($a, $d, $numeros) {
            $la = $a[$k] ?? null;
            $ld = $d[$k] ?? null;
            $rxA = $la?->rx_dbm !== null ? (float) $la->rx_dbm : null;
            $rxD = $ld?->rx_dbm !== null ? (float) $ld->rx_dbm : null;

            return [
                'client_id' => ($la ?? $ld)->client_id, 'puerto_id' => ($la ?? $ld)->puerto_id,
                'numero' => $numeros[($la ?? $ld)->client_id] ?? null,
                'antes_dbm' => $rxA, 'despues_dbm' => $rxD,
                'diferencia_db' => ($rxA !== null && $rxD !== null) ? round($rxD - $rxA, 2) : null,
                'estado_antes' => $la?->estado_onu, 'estado_despues' => $ld?->estado_onu,
            ];
        })->sortBy('client_id')->values()->all();

        return [
            'antes' => $antes ? ['id' => $antes->id, 'capturada_at' => $antes->capturada_at] : null,
            'despues' => $despues ? ['id' => $despues->id, 'capturada_at' => $despues->capturada_at] : null,
            'clientes' => $filas,
        ];
    }
}
