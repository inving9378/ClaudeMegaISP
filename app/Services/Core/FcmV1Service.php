<?php

namespace App\Services\Core;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Enviador único de Firebase Cloud Messaging por HTTP v1 (item #3114).
 *
 * Se activa solo con FIREBASE_PROJECT_ID + FIREBASE_CREDENTIALS_PATH (llave de cuenta de
 * servicio legible, fuera del repo). Sin eso, configurado() es false y no sale nada.
 */
class FcmV1Service
{
    public function configurado(): bool
    {
        $ruta = config('services.firebase.credentials_path');

        return config('services.firebase.project_id') && $ruta && is_readable($ruta);
    }

    /**
     * Envía un aviso a cada token. Nunca lanza: un fallo de Google no debe tumbar la acción que avisa.
     *
     * @return array{sent:int, failed:int, invalidos:string[], error:?string}
     *         invalidos = tokens que Google ya no reconoce (app desinstalada).
     */
    public function enviar(array $tokens, string $titulo, string $cuerpo, array $data = []): array
    {
        $resultado = ['sent' => 0, 'failed' => 0, 'invalidos' => [], 'error' => null];

        try {
            $acceso = $this->tokenDeAcceso();
        } catch (\Throwable $e) {
            $acceso = null;
            Log::warning('FCM v1: no se pudo pedir el token de acceso: ' . $e->getMessage());
        }

        if (! $acceso) {
            $resultado['failed'] = count($tokens);
            $resultado['error'] = 'No se pudo obtener access token OAuth2 de Firebase';

            return $resultado;
        }

        $url = 'https://fcm.googleapis.com/v1/projects/' . config('services.firebase.project_id') . '/messages:send';
        // v1 exige data string=>string.
        $data = array_map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v), $data);

        foreach ($tokens as $token) {
            try {
                $respuesta = Http::withToken($acceso)->timeout(15)->post($url, ['message' => [
                    'token'        => $token,
                    'notification' => ['title' => $titulo, 'body' => $cuerpo],
                    'data'         => (object) $data,
                    'android'      => ['priority' => 'high'],
                ]]);
            } catch (\Throwable $e) {
                $resultado['failed']++;
                Log::warning('FCM v1 envio fallido: ' . $e->getMessage());
                continue;
            }

            if ($respuesta->successful()) {
                $resultado['sent']++;
                continue;
            }

            $resultado['failed']++;
            if ($respuesta->status() === 404 && str_contains($respuesta->body(), 'UNREGISTERED')) {
                $resultado['invalidos'][] = $token;
            }
            Log::warning('FCM v1 envio fallido', ['http_status' => $respuesta->status(), 'error' => mb_substr($respuesta->body(), 0, 300)]);
        }

        return $resultado;
    }

    /** Access token OAuth2 (JWT firmado con la llave de la cuenta de servicio), cacheado ~55 min. */
    private function tokenDeAcceso(): ?string
    {
        return Cache::remember('fcm.v1.token', 3300, function () {
            $sa = json_decode((string) file_get_contents(config('services.firebase.credentials_path')), true);
            if (empty($sa['client_email']) || empty($sa['private_key'])) {
                return null;
            }
            $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $ahora = time();
            $sinFirma = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
                'iss'   => $sa['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => 'https://oauth2.googleapis.com/token',
                'iat'   => $ahora,
                'exp'   => $ahora + 3600,
            ]));
            if (! openssl_sign($sinFirma, $firma, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
                return null;
            }
            $res = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $sinFirma . '.' . $b64($firma),
            ]);

            return $res->successful() ? $res->json('access_token') : null;
        });
    }
}
