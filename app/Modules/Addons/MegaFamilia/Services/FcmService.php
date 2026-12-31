<?php

namespace App\Modules\Addons\MegaFamilia\Services;

use App\Services\Core\FcmV1Service;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente FCM. Usa el enviador HTTP v1 compartido (App\Services\Core\FcmV1Service) si está
 * configurado; si no, cae a la API legacy (server key).
 *
 * Google ya apagó el endpoint legacy: sin las llaves FIREBASE_* los envíos fallan.
 *
 * Server key se lee vía MegaFamiliaSettingsService (BD persistente, item #73),
 * o como fallback de env FCM_SERVER_KEY.
 */
class FcmService
{
    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send';
    private const BATCH_SIZE = 1000; // FCM legacy registration_ids cap

    public function __construct(private MegaFamiliaSettingsService $settings)
    {
    }

    public function send(array $tokens, string $title, string $body, array $data = []): array
    {
        $tokens = array_values(array_unique(array_filter($tokens)));
        if (empty($tokens)) {
            return ['success' => false, 'error' => 'Sin tokens destino', 'sent' => 0];
        }

        if ($this->v1Configured()) {
            return $this->sendV1($tokens, $title, $body, $data);
        }

        $serverKey = $this->serverKey();
        if (! $serverKey) {
            return [
                'success' => false,
                'error' => 'firebase_server_key no configurado en Configuración MegaFamilia ni en FCM_SERVER_KEY env',
                'sent' => 0,
            ];
        }

        $results = ['success' => true, 'sent' => 0, 'failed' => 0, 'batches' => []];

        foreach (array_chunk($tokens, self::BATCH_SIZE) as $batch) {
            $response = Http::withHeaders([
                'Authorization' => 'key=' . $serverKey,
                'Content-Type' => 'application/json',
            ])->timeout(15)->post(self::ENDPOINT, [
                'registration_ids' => $batch,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => $data,
                'priority' => 'high',
            ]);

            $batchResult = [
                'http_status' => $response->status(),
                'count' => count($batch),
            ];

            if (! $response->successful()) {
                $batchResult['error'] = mb_substr($response->body(), 0, 300);
                $results['failed'] += count($batch);
                $results['success'] = false;
                Log::warning('FCM batch failed', $batchResult);
            } else {
                $payload = $response->json();
                $batchResult['fcm_success'] = (int) ($payload['success'] ?? 0);
                $batchResult['fcm_failure'] = (int) ($payload['failure'] ?? 0);
                $results['sent'] += $batchResult['fcm_success'];
                $results['failed'] += $batchResult['fcm_failure'];
            }

            $results['batches'][] = $batchResult;
        }

        return $results;
    }

    private function v1Configured(): bool
    {
        return app(FcmV1Service::class)->configurado();
    }

    private function sendV1(array $tokens, string $title, string $body, array $data): array
    {
        $r = app(FcmV1Service::class)->enviar($tokens, $title, $body, $data);

        return ['success' => $r['failed'] === 0, 'sent' => $r['sent'], 'failed' => $r['failed'], 'batches' => []]
            + ($r['error'] ? ['error' => $r['error']] : []);
    }

    private function serverKey(): ?string
    {
        $key = $this->settings->get('firebase_server_key');
        if (! $key) {
            $key = config('services.firebase.server_key');
        }
        return $key ?: null;
    }
}
