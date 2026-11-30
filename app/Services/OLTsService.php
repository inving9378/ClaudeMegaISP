<?php

namespace App\Services;

use App\Models\GeneralNotification;
use App\Models\Olt;
use App\Models\OltBilling;
use App\Models\OltOdb;
use App\Models\OltOnu;
use App\Models\OltSpeedProfile;
use App\Models\OltTypeONU;
use App\Models\OltUnconfiguredOnu;
use App\Models\OltZone;
use App\Models\User;
use App\Notifications\StandardNotification;
use App\Traits\CleanSignals;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Utils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class OLTsService
{
    use CleanSignals;

    protected $baseUrl;
    protected $apiKey;

    // ── Connection tracking (heartbeat) ───────────────────────────────────────
    // Puede ser singleton en queue workers: resetear al inicio de cada corrida.
    protected bool   $connectionFailed = false;
    protected string $connectionError  = '';

    public function resetConnectionTracking(): void
    {
        $this->connectionFailed = false;
        $this->connectionError  = '';
    }

    public function wasConnectionOk(): bool   { return !$this->connectionFailed; }
    public function getConnectionError(): string { return $this->connectionError; }

    public function __construct()
    {
        $dbCfg = \App\Models\OltSmartoltConfig::isConfigured()
            ? \App\Models\OltSmartoltConfig::current()
            : null;

        $domain          = $dbCfg ? $dbCfg->api_domain : config('services.smartolt.domain');
        $this->baseUrl   = "https://{$domain}/api";
        $this->apiKey    = $dbCfg ? $dbCfg->api_token  : config('services.smartolt.token');
    }

    // ── Budget helpers ────────────────────────────────────────────────────────

    private function budgetCacheKey(): string
    {
        return 'smartolt:budget:' . date('Y-m-d-H');
    }

    private function hourlyBudget(): int
    {
        return (int) config('services.smartolt.hourly_budget', 1000);
    }

    private function trackBudget(int $count = 1): int
    {
        $key = $this->budgetCacheKey();
        if (!Cache::has($key)) {
            Cache::put($key, 0, 3600);
        }
        $used = (int) Cache::increment($key, $count);
        Log::debug(sprintf('[SmartOlt][budget] uso=%d/%d (+%d)', $used, $this->hourlyBudget(), $count));
        return $used;
    }

    private function jitter(): void
    {
        usleep(random_int(50, 250) * 1_000);
    }

    /**
     * Evalúa si el request puede proceder según el presupuesto restante.
     *
     * sync  >= 90 % → retorna array de error controlado (el cron sigue con el siguiente ítem).
     * interactive >= 100 % → lanza excepción con minutos restantes.
     * Al cruzar el 75 % → log info UNA vez por ventana.
     *
     * @return array|null  null = proceder; array = respuesta de error (no ejecutar la llamada).
     */
    private function guardBudget(string $priority, string $endpoint, int $count = 1): ?array
    {
        $key    = $this->budgetCacheKey();
        $used   = (int) Cache::get($key, 0);
        $budget = $this->hourlyBudget();
        $after  = $used + $count;
        $pct    = $budget > 0 ? $after / $budget : 0;

        // ── Aviso único al 75 % ──
        if ($pct >= 0.75) {
            $warnKey = 'smartolt:budget:warn75:' . date('Y-m-d-H');
            if (!Cache::has($warnKey)) {
                Cache::put($warnKey, 1, 3600);
                Log::info(sprintf('[SmartOlt][budget] 75%% alcanzado (%d/%d) — endpoint: %s', $used, $budget, $endpoint));
            }
        }

        // ── Throttle sync al 90 % ──
        if ($priority === 'sync' && $pct >= 0.90) {
            Log::warning(sprintf(
                '[SmartOlt][budget] Throttled sync: %s — uso=%d/%d (%.0f%%)',
                $endpoint, $used, $budget, $pct * 100
            ));
            return [
                'success'          => false,
                'budget_throttled' => true,
                'message'          => "Presupuesto SmartOLT al límite ({$used}/{$budget}), llamada sync diferida a la siguiente ventana.",
            ];
        }

        // ── Bloqueo interactive al 100 % ──
        if ($priority === 'interactive' && $pct >= 1.0) {
            $minutesLeft = max(1, 60 - (int) date('i'));
            Log::error(sprintf(
                '[SmartOlt][budget] Presupuesto agotado: %s — %d/%d — reintenta en ~%d min',
                $endpoint, $used, $budget, $minutesLeft
            ));
            throw new \RuntimeException(
                "Presupuesto SmartOLT agotado ({$used}/{$budget}), reintenta en ~{$minutesLeft} min."
            );
        }

        return null;
    }

    // ── API call paths ────────────────────────────────────────────────────────

    /**
     * $opciones (30-nov-2026): opciones de Guzzle de quien llama. El cierre de una orden revisa la potencia de la ONU
     * y no puede esperar los 120 s del cliente compartido (PotenciaOnuService pide 15).
     */
    public function makeRequest($method, $endpoint, $params = null, string $priority = 'sync', array $opciones = [])
    {
        $blocked = $this->guardBudget($priority, $endpoint);
        if ($blocked !== null) return $blocked;

        if ($priority === 'sync') {
            $this->jitter();
        }
        $this->trackBudget(1);
        try {
            $client = app('SmartOlt');
            $options = $opciones;
            if ($params) {
                $options['form_params'] = $params;
            }
            $response = $client->request($method, $endpoint, $options);
            $data = json_decode($response->getBody(), true);
            return [
                'success' => true,
                ...$data
            ];
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $responseBody = (string) $e->getResponse()->getBody();
                $decodedError = json_decode($responseBody, true);
                $errMsg = $decodedError['message']
                    ?? ('HTTP ' . $e->getResponse()->getStatusCode());
                if (!$this->connectionFailed) {
                    $this->connectionFailed = true;
                    $this->connectionError  = $errMsg;
                }
                return [
                    'success' => false,
                    ...$decodedError,
                    'status_code' => $e->getResponse()->getStatusCode()
                ];
            }
            if (!$this->connectionFailed) {
                $this->connectionFailed = true;
                $this->connectionError  = $e->getMessage();
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        } catch (\Exception $e) {
            if (!$this->connectionFailed) {
                $this->connectionFailed = true;
                $this->connectionError  = $e->getMessage();
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function makeRequestAsync($requests, string $priority = 'sync')
    {
        $n = count($requests);
        $blocked = $this->guardBudget($priority, 'async-batch(' . $n . ')', $n);
        if ($blocked !== null) return $blocked;

        $this->trackBudget($n);
        $client = app('SmartOlt');
        $promises = [];
        foreach ($requests as $key => $value) {
            $options = [];
            if ($value['params']) {
                $options['form_params'] = $value['params'];
            }
            $promises[$key] = $client->requestAsync($value['method'], $value['url'], $options);
        }
        try {
            $results = Utils::settle($promises)->wait();
            return $this->processParallelData($results, array_keys($requests));
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    private function processParallelData(array $results, $keys): array
    {
        $data = [
            'success' => true
        ];
        foreach ($keys as $key) {
            $data[$key] = [
                'success' => false,
                'response' => null
            ];
        }
        foreach ($results as $key => $result) {
            if ($result['state'] === 'fulfilled') {
                $response = $result['value'];
                $body = json_decode($response->getBody()->getContents(), true);
                $data[$key] = [
                    'success' => $response->getStatusCode() === 200,
                    'response' => $body['response']
                ];
            } else {
                $reason = $result['reason'];
                // Un timeout o una conexión caída (ConnectException) no trae respuesta HTTP.
                $response = $reason instanceof RequestException ? $reason->getResponse() : null;
                $body = $response ? json_decode($response->getBody()->getContents(), true) : null;
                $data[$key]['response'] = $body['error'] ?? $reason->getMessage();
                $data[$key]['success'] = false;
                $data['success'] = false;
            }
        }
        return $data;
    }

    public function getAllOnuDataParallel($id)
    {
        $blocked = $this->guardBudget('sync', "olt/{$id}:parallel-3", 3);
        if ($blocked !== null) return $blocked;

        $this->trackBudget(3); // 3 concurrent: get_all_onus_details + get_onus_signals + get_onus_statuses
        $client = app('SmartOlt');
        $promises = [
            'onus' => $client->getAsync('onu/get_all_onus_details?olt_id=' . $id),
            'signals' => $client->getAsync('onu/get_onus_signals?olt_id=' . $id),
            'statuses' => $client->getAsync('onu/get_onus_statuses?olt_id=' . $id),
        ];
        try {
            $results = Utils::settle($promises)->wait();
            return $this->processParallelResponses($results);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getSignalAndStatus($id)
    {
        $blocked = $this->guardBudget('interactive', "onu/{$id}:signal+status", 2);
        if ($blocked !== null) return $blocked;

        $this->trackBudget(2); // 2 concurrent: get_onu_signal + get_onu_status
        $client = app('SmartOlt');
        $promises = [
            'signals' => $client->getAsync('onu/get_onu_signal/' . $id),
            'status' => $client->getAsync('onu/get_onu_status/' . $id),
        ];
        try {
            $results = Utils::settle($promises)->wait();
            $data = [
                'signals' => ['success' => false, 'data' => []],
                'status' => ['success' => false, 'data' => []],
                'success' => true
            ];
            foreach ($results as $key => $result) {
                if ($result['state'] === 'fulfilled') {
                    $response = $result['value'];
                    $body = json_decode($response->getBody()->getContents(), true);
                    $data[$key] = [
                        'success' => $response->getStatusCode() === 200,
                        'data' => $body
                    ];
                } else {
                    $data[$key]['error'] = $result['reason']->getMessage();
                    $data[$key]['success'] = false;
                    $data['success'] = false;
                }
            }
            return $data;
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    private function processParallelResponses(array $results): array
    {
        $data = [
            'onus' => ['success' => false, 'rows' => []],
            'signals' => ['success' => false, 'rows' => []],
            'statuses' => ['success' => false, 'rows' => []],
            'success' => true
        ];
        foreach ($results as $key => $result) {
            if ($result['state'] === 'fulfilled') {
                $response = $result['value'];
                $body = json_decode($response->getBody()->getContents(), true);
                $data[$key] = [
                    'success' => $response->getStatusCode() === 200,
                    'rows' => $key === 'onus' ? $body['onus'] : $body['response']
                ];
            } else {
                $data[$key]['error'] = $result['reason']->getMessage();
                $data[$key]['success'] = false;
                $data['success'] = false;
            }
        }
        return $data;
    }

    public function syncOlts()
    {
        $response = $this->getOlts();
        if ($response['success']) {
            $objects = collect($response['data']);
            DB::transaction(function () use ($objects) {
                $now = now();
                $data = $objects->map(function ($obj) use ($now) {
                    return [
                        'id' => $obj['id'],
                        'name' => $obj['name'],
                        'olt_hardware_version' => $obj['olt_hardware_version'] ?? null,
                        'ip' => $obj['ip'] ?? null,
                        'snmp_port' => $obj['snmp_port'] ?? null,
                        'telnet_port' => $obj['telnet_port'] ?? null,
                        'env_temp' => $obj['env_temp'] ?? null,
                        'uptime' => $obj['uptime'] ?? null,
                        'status' => $obj['status'] ?? 'active',
                        'updated_at' => $now,
                        'created_at' => $now,
                        'last_synced_at' => $now,
                    ];
                })->toArray();
                Olt::upsert($data, ['id'], [
                    'name',
                    'olt_hardware_version',
                    'ip',
                    'snmp_port',
                    'telnet_port',
                    'env_temp',
                    'uptime',
                    'status',
                    'updated_at',
                    'last_synced_at'
                ]);
                return [
                    'success' => true
                ];
            });
            $this->avisarOltsAusentes($objects->pluck('id')->all());
        }
        return $response;
    }

    /**
     * #2116: el sync nunca da de baja OLTs, porque la llave foránea borra en cascada sus ONUs, tarjetas
     * y puertos, y una respuesta parcial de SmartOLT no prueba que el equipo ya no exista. Las ausentes
     * solo se registran y se avisan (un aviso igual por día).
     */
    private function avisarOltsAusentes(array $idsRecibidos): void
    {
        // toBase: solo id y nombre, sin los atributos añadidos del modelo.
        $ausentes = Olt::whereNotIn('id', $idsRecibidos)->orderBy('id')->toBase()->get(['id', 'name']);
        if ($ausentes->isEmpty()) {
            return;
        }
        $lista = $ausentes->map(fn ($olt) => "{$olt->id} {$olt->name}")->implode(', ');
        Log::warning('[smartolt:sync-inventory] OLTs ausentes en la respuesta de SmartOLT; no se borran', [
            'ausentes'  => $ausentes->map(fn ($olt) => (array) $olt)->all(),
            'recibidas' => count($idsRecibidos),
        ]);
        try {
            $descripcion = "SmartOLT no devolvió estas OLTs: {$lista}. No se borró nada; la baja es manual.";
            $yaAvisado = GeneralNotification::where('code', 'olt-ausente-smartolt')
                ->where('description', $descripcion)
                ->whereDate('created_at', today())
                ->exists();
            if ($yaAvisado) {
                return;
            }
            $aviso = new GeneralNotification();
            $aviso->priority    = 'Alta';
            $aviso->title       = "OLTs ausentes en SmartOLT: {$ausentes->count()}";
            $aviso->description = $descripcion;
            $aviso->code        = 'olt-ausente-smartolt';
            $aviso->base_url    = '/olts';
            $aviso->save();
            Notification::send(User::admin()->get(), new StandardNotification($aviso));
        } catch (\Throwable $e) {
            // El aviso no debe tumbar la sincronización
            Log::error('[smartolt:sync-inventory] no se pudo avisar de OLTs ausentes: ' . $e->getMessage());
        }
    }

    public function syncBillings()
    {
        $response = $this->billings();
        if ($response['success']) {
            $objects = collect($response['response']['olts']);
            DB::transaction(function () use ($objects) {
                $now = now();
                $data = $objects->map(function ($obj) use ($now) {
                    return [
                        'id' => $obj['olt_id'],
                        'name' => $obj['olt_name'],
                        'status' => $obj['olt_subscription_status'],
                        'end_subscription' => $obj['olt_subscription_end_date'],
                        'updated_at' => $now,
                        'created_at' => $now,
                        'last_synced_at' => $now,
                    ];
                })->toArray();
                OltBilling::upsert($data, ['id'], [
                    'name',
                    'status',
                    'end_subscription',
                    'updated_at',
                    'last_synced_at'
                ]);
                OltBilling::whereNotIn('id', $objects->pluck('olt_id'))
                    ->delete();
                return [
                    'success' => true
                ];
            });
        }
        return $response;
    }

    public function syncTemperatures()
    {
        $response = $this->getUpTimeEnviromentTemperatureByOlt();
        if (!$response['success']) {
            return $response;
        }
        $objects = collect($response['response']);
        if ($objects->isEmpty()) {
            return [
                'success' => false,
                'message' => 'No existen datos para sincronizar'
            ];
        }
        try {
            DB::transaction(function () use ($objects) {
                $now = now();
                $chunkSize = 1000;
                $ids = $objects->pluck('olt_id')->toArray();
                $exists = Olt::whereIn('id', $ids)->get()->keyBy('id');
                $dataByOltId = $objects->filter(function ($obj) use ($exists) {
                    return $exists->has($obj['olt_id']);
                })->map(function ($obj) use ($now) {
                    $id = $obj['olt_id'];
                    $data =  [
                        'id' => $id,
                        'uptime' => $obj['uptime'],
                        'env_temp' => $obj['env_temp'],
                        'updated_at' => $now,
                        'last_synced_at' => $now,
                        'name' => $obj['olt_name']
                    ];
                    return $data;
                })->values()->toArray();
                foreach (array_chunk($dataByOltId, $chunkSize) as $chunk) {
                    Olt::upsert($chunk, ['smart_olt'], [
                        'name',
                        'uptime',
                        'env_temp',
                        'updated_at',
                        'last_synced_at'
                    ]);
                }
            });
            return ['success' => true];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
    }

    /**
     * Borra las ONUs locales que SmartOLT ya no reporta, con freno (#1682, #2112): una respuesta
     * parcial no debe borrar ONUs. Si la baja supera el umbral frente al conteo local, se omite
     * el borrado (las altas/actualizaciones ya se aplicaron) y se registra.
     */
    private function borrarOnusAusentes(string $origen, array $oltIds, \Illuminate\Support\Collection $snsRecibidos): void
    {
        $locales = OltOnu::whereIn('olt_id', $oltIds)->count();
        $aBorrar = OltOnu::whereIn('olt_id', $oltIds)->whereNotIn('sn', $snsRecibidos)->count();
        $umbral = (float) config('services.smartolt.sync_max_baja_pct', 30);
        if ($aBorrar > 0 && $locales >= 10 && ($aBorrar / $locales * 100) > $umbral) {
            \Log::warning($origen . ': borrado omitido por respuesta sospechosa de SmartOLT', [
                'locales' => $locales, 'a_borrar' => $aBorrar, 'umbral_pct' => $umbral,
            ]);
        } elseif ($aBorrar > 0) {
            OltOnu::whereIn('olt_id', $oltIds)->whereNotIn('sn', $snsRecibidos)->delete();
        }
    }

    public function syncOnusStatus()
    {
        $response = $this->getONUsStatus();
        if (!$response['success']) {
            return $response;
        }
        $objects = collect($response['response']);
        if ($objects->isEmpty()) {
            return [
                'success' => false,
                'message' => 'No existen datos para sincronizar'
            ];
        }
        try {
            DB::transaction(function () use ($objects) {
                $now = now();
                $chunkSize = 1000;

                $oltIds = $objects->pluck('olt_id')->unique()->filter()->toArray();
                $olts = Olt::whereIn('id', $oltIds)->get()->keyBy('id');

                $dataToUpdate = $objects->filter(function ($obj) use ($olts) {
                    return $olts->has($obj['olt_id']);
                })->map(function ($obj) use ($now) {
                    return [
                        'sn'             => $obj['sn'],
                        'olt_id'         => $obj['olt_id'],
                        'unique_external_id' => $obj['unique_external_id'],
                        'board' => $obj['board'],
                        'port' => $obj['port'],
                        'onu' => $obj['onu'],
                        'zone_id' => $obj['zone_id'],
                        'status'         => $obj['status'],
                        'updated_at'     => $now,
                        'last_synced_at' => $now
                    ];
                })->values()->toArray();

                // Separar por unique_external_id: los que tienen se deducan por él
                // (olt_id en update: si la ONU cambió de OLT, actualizar)
                $withExt    = array_values(array_filter($dataToUpdate, fn($r) => !empty($r['unique_external_id'])));
                $withoutExt = array_values(array_filter($dataToUpdate, fn($r) =>  empty($r['unique_external_id'])));

                foreach (array_chunk($withExt, $chunkSize) as $chunk) {
                    OltOnu::upsert($chunk, ['unique_external_id'], [
                        'status', 'olt_id', 'sn', 'board', 'port', 'onu', 'zone_id',
                        'updated_at', 'last_synced_at',
                    ]);
                }
                foreach (array_chunk($withoutExt, $chunkSize) as $chunk) {
                    OltOnu::upsert($chunk, ['sn', 'olt_id'], [
                        'status', 'unique_external_id', 'board', 'port', 'onu', 'zone_id',
                        'updated_at', 'last_synced_at',
                    ]);
                }

                $this->borrarOnusAusentes('syncOnusStatus', $oltIds, $objects->pluck('sn'));
            });
            return ['success' => true];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
        return ['success' => true];
    }

    public function syncOnusSignals()
    {
        $response = $this->getONUsSignals();
        if (!$response['success']) {
            return $response;
        }
        $objects = collect($response['response']);
        if ($objects->isEmpty()) {
            return [
                'success' => false,
                'message' => 'No existen datos para sincronizar'
            ];
        }
        try {
            DB::transaction(function () use ($objects) {
                $now = now();
                $chunkSize = 1000;

                $oltIds = $objects->pluck('olt_id')->unique()->filter()->toArray();
                $olts = Olt::whereIn('id', $oltIds)->get()->keyBy('id');

                $dataToUpdate = $objects->filter(function ($obj) use ($olts) {
                    return $olts->has($obj['olt_id']);
                })->map(function ($obj) use ($now, $olts) {
                    return [
                        'sn' => $obj['sn'],
                        'olt_id' => $obj['olt_id'],
                        'unique_external_id' => $obj['unique_external_id'],
                        'board' => $obj['board'],
                        'port' => $obj['port'],
                        'onu' => $obj['onu'],
                        'zone_id' => $obj['zone_id'],
                        'signal' => $obj['signal'],
                        'signal_1310' => $this->cleanSignal($obj['signal_1310']),
                        'signal_1490' => $this->cleanSignal($obj['signal_1490']),
                        'updated_at' => $now,
                        'last_synced_at' => $now
                    ];
                })->values()->toArray();

                $withExt    = array_values(array_filter($dataToUpdate, fn($r) => !empty($r['unique_external_id'])));
                $withoutExt = array_values(array_filter($dataToUpdate, fn($r) =>  empty($r['unique_external_id'])));

                foreach (array_chunk($withExt, $chunkSize) as $chunk) {
                    OltOnu::upsert($chunk, ['unique_external_id'], [
                        'signal', 'signal_1490', 'signal_1310',
                        'olt_id', 'sn', 'board', 'port', 'onu', 'zone_id',
                        'updated_at', 'last_synced_at',
                    ]);
                }
                foreach (array_chunk($withoutExt, $chunkSize) as $chunk) {
                    OltOnu::upsert($chunk, ['sn', 'olt_id'], [
                        'signal', 'signal_1490', 'signal_1310',
                        'unique_external_id', 'board', 'port', 'onu', 'zone_id',
                        'updated_at', 'last_synced_at',
                    ]);
                }

                $this->borrarOnusAusentes('syncOnusSignals', $oltIds, $objects->pluck('sn'));
            });
            return ['success' => true];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
        return ['success' => true];
    }

    public function syncUnconfiguredOnus($id = null)
    {
        $response = $this->getUnconfiguredONUs($id);
        if (!$response['success']) {
            return $response;
        }
        $objects = collect($response['response']);
        if ($objects->isEmpty()) {
            OltUnconfiguredOnu::truncate();
            return [
                'success' => false,
                'message' => 'No existen datos para sincronizar'
            ];
        }
        try {
            DB::transaction(function () use ($objects) {
                $now = now();
                $chunkSize = 1000;

                $oltIds = $objects->pluck('olt_id')->unique()->filter()->toArray();
                $olts = Olt::whereIn('id', $oltIds)->get()->keyBy('id');

                $sns = $objects->pluck('sn')->toArray();

                $dataToUpdate = $objects->filter(function ($obj) use ($olts) {
                    return $olts->has($obj['olt_id']);
                })->map(function ($obj) use ($now, $olts) {
                    return [
                        'olt_id' => $olts[$obj['olt_id']]->id,
                        'board' => $obj['board'],
                        'port' => $obj['port'],
                        'pon_type' => $obj['pon_type'],
                        'pon_description' => $obj['pon_description'],
                        'sn' => $obj['sn'],
                        'onu_type_name' => $obj['onu_type_name'],
                        'updated_at' => $now,
                        'last_synced_at' => $now
                    ];
                })->values()->toArray();

                foreach (array_chunk($dataToUpdate, $chunkSize) as $chunk) {
                    OltUnconfiguredOnu::upsert(
                        $chunk,
                        ['sn'],
                        [
                            'pon_type',
                            'sn',
                            'onu_type_name',
                            'pon_description',
                            'updated_at',
                            'last_synced_at'
                        ]
                    );
                }

                OltUnconfiguredOnu::whereNotIn('sn', $sns)->delete();
            });
            return ['success' => true];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
        return ['success' => true];
    }

    public function syncSpeedProfiles()
    {
        $response = $this->getSpeedProfiles();
        if ($response['success']) {
            $objects = collect($response['response']);
            DB::transaction(function () use ($objects) {
                $now = now();
                $data = $objects->map(function ($obj) use ($now) {
                    return [
                        'id' => $obj['id'],
                        'name' => $obj['name'],
                        'speed' => $obj['speed'],
                        'direction' => $obj['direction'],
                        'type' => $obj['type'],
                        'updated_at' => $now,
                        'created_at' => $now,
                        'last_synced_at' => $now,
                    ];
                })->toArray();
                OltSpeedProfile::upsert($data, ['id'], [
                    'name',
                    'speed',
                    'direction',
                    'type',
                    'updated_at',
                    'last_synced_at'
                ]);
                OltSpeedProfile::whereNotIn('id', $objects->pluck('id'))
                    ->delete();
                return [
                    'success' => true
                ];
            });
        }
        return $response;
    }

    public function syncZones()
    {
        $response = $this->getZones();
        if ($response['success']) {
            $objects = collect($response['response']);
            DB::transaction(function () use ($objects) {
                $now = now();
                $data = $objects->map(function ($obj) use ($now) {
                    return [
                        'id' => $obj['id'],
                        'name' => $obj['name'],
                        'updated_at' => $now,
                        'created_at' => $now,
                        'last_synced_at' => $now,
                    ];
                })->toArray();
                OltZone::upsert($data, ['id'], [
                    'name',
                    'updated_at',
                    'last_synced_at'
                ]);
                OltZone::whereNotIn('id', $objects->pluck('id'))
                    ->delete();
                return [
                    'success' => true
                ];
            });
        }
        return $response;
    }

    public function syncTypeOnus()
    {
        $response = $this->getTypeONUs();
        if ($response['success']) {
            $objects = collect($response['response']);
            DB::transaction(function () use ($objects) {
                $now = now();
                $data = $objects->map(function ($obj) use ($now) {
                    return [
                        'id' => $obj['id'],
                        'name' => $obj['name'],
                        'pon_type' => $obj['pon_type'],
                        'capability' => $obj['capability'],
                        'ethernet_ports' => $obj['ethernet_ports'],
                        'wifi_ports' => $obj['wifi_ports'],
                        'voip_ports' => $obj['voip_ports'],
                        'catv' => $obj['catv'],
                        'allow_custom_profiles' => $obj['allow_custom_profiles'],
                        'updated_at' => $now,
                        'created_at' => $now,
                        'last_synced_at' => $now,
                    ];
                })->toArray();
                OltTypeONU::upsert($data, ['id'], [
                    'name',
                    'updated_at',
                    'last_synced_at'
                ]);
                OltTypeONU::whereNotIn('id', $objects->pluck('id'))
                    ->delete();
            });
        }
        return $response;
    }

    public function syncODBs()
    {
        $response = $this->getODBs();
        if ($response['success']) {
            $objects = collect($response['response']);
            DB::transaction(function () use ($objects) {
                $now = now();
                $data = $objects->map(function ($obj) use ($now) {
                    return [
                        'id' => $obj['id'],
                        'name' => $obj['name'],
                        'latitude' => $obj['latitude'],
                        'longitude' => $obj['longitude'],
                        'zone_id' => $obj['zone_id'],
                        'zone_name' => $obj['zone_name'],
                        'updated_at' => $now,
                        'created_at' => $now,
                        'last_synced_at' => $now,
                    ];
                })->toArray();
                OltOdb::upsert($data, ['id'], [
                    'name',
                    'latitude',
                    'longitude',
                    'zone_id',
                    'zone_name',
                    'updated_at',
                    'last_synced_at'
                ]);
                OltOdb::whereNotIn('id', $objects->pluck('id'))
                    ->delete();
                return [
                    'success' => true
                ];
            });
        }
        return $response;
    }

    public function syncOnu($onu)
    {
        $response = $this->getOnuDetailsByExternalId($onu->unique_external_id);
        if ($response['success']) {
            $data = $this->getNormalizedData($response['onu_details']);
            $onu->update($data);
            $onu->refresh();
            return [
                'success' => true,
                'onu' => $onu
            ];
        }
        return $response;
    }

    public function syncSignal($id)
    {
        $onu = OltOnu::firstWhere('unique_external_id', $id);
        if ($onu) {
            $response = $this->getSignalByExternalId($onu->unique_external_id);
            if ($response['success']) {
                $onu->signal = $response['onu_signal'] !== '-' ? $response['onu_signal'] : 'Unknow';
                $onu->signal_1310 = $this->cleanSignal($response['onu_signal_1310']);
                $onu->signal_1490 = $this->cleanSignal($response['onu_signal_1490']);
                $onu->last_synced_at = now();
                $onu->save();
                return [
                    'success' => true,
                    'onu' => $onu
                ];
            }
            return $response;
        }

        return [
            'onu' => null,
            'success' => false
        ];
    }
    public function syncSignalsAndStatus($onu)
    {
        if ($onu->unique_external_id) {
            $response = $this->getSignalAndStatus($onu->unique_external_id);
            if ($response['success']) {
                $signals = $response['signals'];
                $status = $response['status'];
                if ($signals['success']) {
                    $onu->signal_1310 = $this->cleanSignal($signals['data']['onu_signal_1310']);
                    $onu->signal_1490 = $this->cleanSignal($signals['data']['onu_signal_1490']);
                    $onu->signal = $signals['data']['onu_signal'];
                }
                if ($status['success']) {
                    $onu->status = $status['data']['onu_status'];
                    $onu->last_status_change = !empty($status['data']['last_status_change']) ? $status['data']['last_status_change'] : null;
                }
                $onu->last_synced_at = now();
                $onu->save();
                return [
                    'success' => true,
                    'onu' => $onu
                ];
            }
            return $response;
        }

        return [
            'onu' => null,
            'success' => false
        ];
    }

    public function getNormalizedData($obj, $now = null, $freshSignal = null, $freshStatus = null)
    {
        $now = $now ?? now();
        $data = [
            'sn' => $obj['sn'],
            'unique_external_id' => $obj['unique_external_id'] ?? $obj['sn'],
            'board' => trim($obj['board']) === '' ? null : $obj['board'],
            'port' => trim($obj['port']) === '' ? null : $obj['port'],
            'administrative_status' => $obj['administrative_status'],
            'address' => $obj['address'],
            'mode' => $obj['mode'],
            'name' => $obj['name'],
            'onu' => $obj['onu'],
            'pon_type' => $obj['pon_type'],
            'onu_type_id' => $obj['onu_type_id'],
            'onu_type_name' => $obj['onu_type_name'],
            'status' => $freshStatus['status'] ?? $obj['status'],
            'zone_id' => $obj['zone_id'],
            'zone_name' => $obj['zone_name'],
            'olt_id' => $obj['olt_id'],
            'olt_name' => $obj['olt_name'],
            'tr069' => $obj['tr069'],
            'tr069_profile' => $obj['tr069_profile'],
            'catv' => $obj['catv'],
            'mgmt_ip_address' => $obj['mgmt_ip_address'] ?? null,
            'mgmt_ip_mode' => $obj['mgmt_ip_mode'] ?? null,
            'mgmt_ip_service_port' => $obj['mgmt_ip_service_port'] ?? null,
            'mgmt_ip_vlan' => $obj['mgmt_ip_vlan'] ?? null,
            'mgmt_ip_subnet_mask' => $obj['mgmt_ip_subnet_mask'] ?? null,
            'mgmt_ip_default_gateway' => $obj['mgmt_ip_default_gateway'] ?? null,
            'mgmt_ip_dns1' => $obj['mgmt_ip_dns1'] ?? null,
            'mgmt_ip_dns2' => $obj['mgmt_ip_dns2'] ?? null,
            'mgmt_ip_cvlan' => $obj['mgmt_ip_cvlan'] ?? null,
            'mgmt_ip_svlan' => $obj['mgmt_ip_svlan'] ?? null,
            'mgmt_ip_tag_transform_mode' => $obj['mgmt_ip_tag_transform_mode'] ?? null,
            'custom_template_name' => $obj['custom_template_name'] ?? null,
            'ip_address' => $obj['ip_address'],
            'subnet_mask' => $obj['subnet_mask'],
            'default_gateway' => $obj['default_gateway'],
            'dns1' => $obj['dns1'],
            'dns2' => $obj['dns2'],
            'username' => $obj['username'],
            'password' => \App\Casts\SecretoCifrado::cifrar($obj['password']),
            'wan_mode' => $obj['wan_mode'],
            'vlan' => $obj['vlan'] ?? null,
            'odb_name' => $obj['odb_name'],
            'longitude' => $obj['longitude'],
            'latitude' => $obj['latitude'],
            'contact' => $obj['contact'],
            'voip_service' => $obj['voip_service'],
            'signal' => $freshSignal['signal'] ?? $obj['signal'],
            'signal_1310' => $this->cleanSignal($freshSignal['signal_1310'] ?? $obj['signal_1310']),
            'signal_1490' => $this->cleanSignal($freshSignal['signal_1490'] ?? $obj['signal_1490']),
            'authorization_date' => $obj['authorization_date'],
            'service_ports' => $obj['service_ports'],
            'ethernet_ports' => $obj['ethernet_ports'],
            'wifi_ports' => $obj['wifi_ports'],
            'voip_ports' => $obj['voip_ports'],
            'updated_at' => $now,
            'last_synced_at' => $now,
        ];
        return $data;
    }

    public function getOlts()
    {
        $response = $this->makeRequest('GET', 'system/get_olts');
        if ($response['success']) {
            $data = $response['response'];
            $timeEnvTemp = $this->getUpTimeEnviromentTemperatureByOlt();
            if ($timeEnvTemp['success']) {
                $merged = collect($data)->map(function ($item) use ($timeEnvTemp) {
                    $match = collect($timeEnvTemp['response'])->firstWhere('olt_id', $item['id']);
                    return $match ? array_merge($item, $match) : $item;
                })->toArray();
                $data = $merged;
            }
            return [
                'success' => true,
                'data' => $data
            ];
        }
        return $response;
    }

    public function getZones()
    {
        return $this->makeRequest('get', 'system/get_zones');
    }

    public function getSpeedProfiles()
    {
        return $this->makeRequest('get', 'system/get_speed_profiles');
    }

    public function getODBs()
    {
        return $this->makeRequest('get', 'system/get_odbs');
    }

    public function getTypeONUs()
    {
        return $this->makeRequest('get', 'system/get_onu_types');
    }

    public function getUpTimeEnviromentTemperatureByOlt()
    {
        return $this->makeRequest('get', 'olt/get_olts_uptime_and_env_temperature');
    }

    public function getCardsByOlt($id)
    {
        return $this->makeRequest('get', 'system/get_olt_cards_details/' . $id);
    }

    public function getPonPortsByOlt($id)
    {
        return $this->makeRequest('get', 'system/get_olt_pon_ports_details/' . $id);
    }

    public function getOutagePONsByOlt($id)
    {
        return $this->makeRequest('get', 'system/get_outage_pons/' . $id);
    }

    public function getUplinkPortsByOlt($id)
    {
        return $this->makeRequest('get', 'system/get_olt_uplink_ports_details/' . $id);
    }

    public function getVLANsByOlt($id)
    {
        return $this->makeRequest('get', 'olt/get_vlans/' . $id);
    }

    public function getUnconfiguredONUs($id = null)
    {
        if (isset($id)) {
            return $this->makeRequest('get', 'onu/unconfigured_onus_for_olt/' . $id);
        }
        return $this->makeRequest('get', 'onu/unconfigured_onus');
    }

    public function getONUsByOlt($id)
    {
        return $this->makeRequest('get', 'onu/get_all_onus_details?olt_id=' . $id);
    }

    public function getONUsSignals($id = null)
    {
        if (isset($id)) {
            return $this->makeRequest('get', 'onu/get_onus_signals?olt_id=' . $id);
        }
        return $this->makeRequest('get', 'onu/get_onus_signals');
    }

    public function getONUsStatus($id = null)
    {
        if (isset($id)) {
            return $this->makeRequest('get', 'onu/get_onus_statuses?olt_id=' . $id);
        }
        return $this->makeRequest('get', 'onu/get_onus_statuses');
    }

    public function getSignalByExternalId($id, string $priority = 'sync', array $opciones = [])
    {
        return $this->makeRequest('get', 'onu/get_onu_signal/' . $id, null, $priority, $opciones);
    }

    public function getStatusByExternalId($id)
    {
        return $this->makeRequest('get', 'onu/get_onu_status/' . $id);
    }

    public function registerOnu($onu)
    {
        return $this->makeRequest('post', 'onu/authorize_onu', $onu, 'interactive');
    }

    public function getOnuDetailsBySN($sn)
    {
        return $this->makeRequest('get', 'onu/get_onus_details_by_sn/' . $sn);
    }

    public function getOnuDetailsByExternalId($id)
    {
        return $this->makeRequest('get', 'onu/get_onu_details/' . $id);
    }

    public function getGraphRequest($method, $endpoint)
    {
        $blocked = $this->guardBudget('interactive', $endpoint);
        if ($blocked !== null) return $blocked;

        $this->trackBudget(1);
        try {
            $client = app('SmartOlt');
            $response = $client->request($method, $endpoint);
            return [
                'success' => true,
                'image' => 'data:image/png;base64,' . base64_encode($response->getBody()->getContents())
            ];
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $responseBody = (string) $e->getResponse()->getBody();
                $decodedError = json_decode($responseBody, true);
                return [
                    'success' => false,
                    ...$decodedError,
                    'status_code' => $e->getResponse()->getStatusCode()
                ];
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getTrafficGraph($id)
    {
        return $this->getGraphRequest('get', 'onu/get_onu_traffic_graph/' . $id . '/hourly');
    }

    public function getSignalGraph($id)
    {
        return $this->getGraphRequest('get', 'onu/get_onu_signal_graph/' . $id . '/hourly');
    }

    public function getImageONU($id)
    {
        return $this->getGraphRequest('get', 'system/get_onu_type_image/' . $id);
    }

    public function getMgmTIp($id)
    {
        return $this->makeRequest('get', 'onu/get_mgmt_ip_address/' . $id, null, 'interactive');
    }

    public function getIpAddress($id)
    {
        return $this->makeRequest('get', 'onu/get_ip_address/' . $id, null, 'interactive');
    }

    public function resyncONUConfig($id)
    {
        return $this->makeRequest('post', 'onu/resync_config/' . $id, null, 'interactive');
    }

    public function rebootONU($id)
    {
        return $this->makeRequest('post', 'onu/reboot/' . $id, null, 'interactive');
    }

    public function moveONU($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/move/' . $onuExternalId, $data, 'interactive');
    }

    public function updateONULocation($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/update_location_details/' . $onuExternalId, $data, 'interactive');
    }

    public function updateExternalId($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/update_unique_external_id/' . $onuExternalId, $data, 'interactive');
    }

    public function changeAttachedVlans($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/update_attached_vlans/' . $onuExternalId, $data, 'interactive');
    }

    public function updateServicePort($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/update_service_port/' . $onuExternalId, $data, 'interactive');
    }

    public function configureEhernetPort($onuExternalId, $data, $type = 'lan')
    {
        return $this->makeRequest('post', sprintf('onu/set_ethernet_port_%s/%s', Str::lower($type), $onuExternalId), $data, 'interactive');
    }

    public function configureWifiPort($onuExternalId, $data, $type = 'lan')
    {
        return $this->makeRequest('post', sprintf('onu/set_wifi_port_%s/%s', Str::lower($type), $onuExternalId), $data, 'interactive');
    }

    public function setOnuMgmtIp($onuExternalId, $data, $type = 'inactive')
    {
        return $this->makeRequest('post', sprintf('onu/set_onu_mgmt_ip_%s/%s', Str::lower($type), $onuExternalId), $data, 'interactive');
    }

    public function setWanMode($onuExternalId, $mode = 'setup_via_onu_webpage', $data)
    {
        return $this->makeRequest('post', sprintf('onu/set_onu_wan_mode_%s/%s', Str::lower($mode), $onuExternalId), $data, 'interactive');
    }

    public function setOnuVoipPort($id, $status, $data)
    {
        return $this->makeRequest('post', sprintf('onu/%s_onu_voip_port/%s', $status, $id), $data, 'interactive');
    }

    public function updateChannel($id, $data)
    {
        return $this->makeRequest('post', 'onu/update_pon_channel/' . $id, $data, 'interactive');
    }

    // public function updateMode($id, $data)
    // {
    //     return $this->makeRequest('post', 'onu/update_onu_mode/' . $id, $data);
    // }

    public function updateMgmtAndVoIp($onuExternalId, $data)
    {
        $tr069 = $data['tr069'];
        $voIp = $data['voIp'];
        $requests = [
            'tr069' => [
                'method' => 'post',
                'url' => sprintf('onu/%s_tr069/%s', $tr069['status'], $onuExternalId),
                'params' => $tr069['attr_to_server']
            ],
            'voIp' => [
                'method' => 'post',
                'url' => sprintf('onu/set_onu_voip_%s/%s', $voIp['status'], $onuExternalId),
                'params' => $voIp['attr_to_server']
            ]
        ];
        return $this->makeRequestAsync($requests, 'interactive');
    }

    public function updateMode($onuExternalId, $data)
    {
        $vlan = $data['vlan'];
        $wanMode = $data['wanMode'] ?? null;
        $onuMode = $data['onuMode'];
        $requests = [
            'vlan' => [
                'method' => 'post',
                'url' => sprintf('onu/update_main_vlan/%s', $onuExternalId),
                'params' => $vlan['attr_to_server']
            ],
            'onuMode' => [
                'method' => 'post',
                'url' => 'onu/update_onu_mode/' . $onuExternalId,
                'params' => $onuMode['attr_to_server']
            ],
        ];
        if ($wanMode) {
            $requests['wanMode'] = [
                'method' => 'post',
                'url' => sprintf('onu/set_onu_wan_mode_%s/%s', Str::lower($wanMode['mode']), $onuExternalId),
                'params' => $wanMode['attr_to_server']
            ];
        }
        return $this->makeRequestAsync($requests, 'interactive');
    }

    public function changeOnuType($onuExternalId, $data)
    {
        $type = $data['type'];
        $profile = $data['profile'];
        $requests = [
            'type' => [
                'method' => 'post',
                'url' => 'onu/change_onu_type/' . $onuExternalId,
                'params' => $type['attr_to_server']
            ],
            'profile' => [
                'method' => 'post',
                'url' => 'onu/change_custom_profile/' . $onuExternalId,
                'params' => $profile['attr_to_server']
            ],
        ];
        return $this->makeRequestAsync($requests, 'interactive');
    }

    public function shutdownEhernetPort($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/shutdown_ethernet_port/' . $onuExternalId, $data, 'interactive');
    }

    public function shutdownWifiPort($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/shutdown_wifi_port/' . $onuExternalId, $data, 'interactive');
    }

    public function enableDisableONU($id, $enable)
    {
        return $this->makeRequest('post', 'onu/' . ($enable ? 'enable' : 'disable') . '/' . $id, null, 'interactive');
    }

    public function removeONU($id)
    {
        return $this->makeRequest('post', 'onu/delete/' . $id, null, 'interactive');
    }

    public function addZone($data)
    {
        return $this->makeRequest('post', 'system/add_zone', $data, 'interactive');
    }

    public function addOdb($data)
    {
        return $this->makeRequest('post', 'system/add_odb', $data, 'interactive');
    }

    public function addTypeOnu($data)
    {
        return $this->makeRequest('post', 'system/add_onu_type', $data, 'interactive');
    }

    public function addVlan($id, $data)
    {
        return $this->makeRequest('post', 'olt/add_vlan/' . $id, $data, 'interactive');
    }

    public function getFullStatus($onuExternalId)
    {
        return $this->makeRequest('get', 'onu/get_onu_full_status_info/' . $onuExternalId, null, 'interactive');
    }

    public function getRunningConfig($onuExternalId)
    {
        return $this->makeRequest('get', 'onu/get_running_config/' . $onuExternalId, null, 'interactive');
    }

    public function changeWebUserPass($onuExternalId)
    {
        return $this->makeRequest('post', 'onu/change_web_user_pass/' . $onuExternalId, null, 'interactive');
    }

    public function setCATV($onuExternalId, $catv = 'enable')
    {
        return $this->makeRequest('post', sprintf('onu/%s_catv/%s', $catv, $onuExternalId), null, 'interactive');
    }

    public function billings()
    {
        return $this->makeRequest('get', sprintf('system/get_billing_details'));
    }

    public function updateSpeedProfile($onuExternalId, $data)
    {
        return $this->makeRequest('post', 'onu/update_onu_speed_profiles/' . $onuExternalId, $data);
    }

    public function updateBulkSpeedProfile($data)
    {
        return $this->makeRequest('post', 'onu/bulk_update_speed_profiles', $data);
    }

    public function syncSpeedProfilesFromOnus($onus)
    {
        $success = 0;
        $errors = 0;
        foreach ($onus as $o) {
            $response = $this->getOnuDetailsByExternalId($o->unique_external_id);
            if ($response['success']) {
                $o->service_ports = $response['onu_details']['service_ports'];
                $o->save();
                $success++;
            } else {
                $errors++;
            }
        }
        return [
            'success' => $success,
            'errors' => $errors
        ];
    }
}
