<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'cache' => [
        'center_map_latitude' => env('CENTER_MAP_LATITUDE'),
        'center_map_longitude' => env('CENTER_MAP_LONGITUDE')
    ],

    'smartolt' => [
        'domain'        => env('SMARTOLT_DOMAIN'),
        'token'         => env('SMARTOLT_TOKEN'),
        'ttl'           => env('SMARTOLT_TTL', 120),
        'hourly_budget' => env('SMARTOLT_HOURLY_BUDGET', 1000),
        'verify_ssl'    => env('VERIFY_SSL', true),
        'proxy'         => env('PROXY'),
        // #2104: sin estos topes Guzzle espera para siempre a un SmartOLT que no contesta (segundos).
        'connect_timeout' => env('SMARTOLT_CONNECT_TIMEOUT', 10),
        'timeout'         => env('SMARTOLT_TIMEOUT', 120),
        // #2104: tope total de smartolt:sync-critical y vida de su candado en el programador. El candado
        // debe durar más que el tope más un timeout, para no encimar dos corridas.
        'sync_max_seconds'  => env('SMARTOLT_SYNC_MAX_SECONDS', 540),
        'sync_lock_minutes' => env('SMARTOLT_SYNC_LOCK_MINUTES', 15),
    ],

    'anthropic' => [
        'key' => env('CLAUDE_API_KEY'),
        'model' => env('CLAUDE_MODEL', 'claude-sonnet-4-6'),
        'endpoint' => env('CLAUDE_API_ENDPOINT', 'https://api.anthropic.com/v1/messages'),
        // #1076 — pesos por dólar con que ClaudeApiClient anota el costo de cada llamada en el log.
        'tipo_cambio_mxn' => (float) env('ANTHROPIC_TIPO_CAMBIO_MXN', 19),
    ],

    // Respaldo #2 (tras el Hub api_integrations) de UsesApiIntegration::resolveApiKey()
    // para el provider 'openai' — ver el mapa ENV_FALLBACK_CONFIG_MAP en ese trait.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
    ],

    // Respaldo #2 (tras el Hub api_integrations) de UsesApiIntegration::resolveApiKey()
    // para el provider 'google-maps' — ver el mapa ENV_FALLBACK_CONFIG_MAP en ese trait.
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    // Firebase Cloud Messaging (item #101/#72) — sin valores hasta que #72 (greenfield)
    // provea el proyecto real. Con project_id vacío, PushChannel (Flotas) rechaza el
    // envío en vez de fingir éxito.
    'firebase' => [
        'project_id'       => env('FIREBASE_PROJECT_ID'),
        'credentials_path' => env('FIREBASE_CREDENTIALS_PATH'),
        // Server key legacy FCM (HTTP API), compartida por MegaFamilia (FcmService)
        // y Talento (TalentoMobileApiController) — una sola clave, un solo lugar.
        'server_key'       => env('FCM_SERVER_KEY'),
    ],

    // Twilio SMS — OTP MegaFamilia (#496). Sin llaves, el envío falla limpio (ver TwilioSmsChannel).
    'twilio' => [
        'sid'   => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from'  => env('TWILIO_FROM_NUMBER'),
    ],

    // Huawei OLT (motor propio — B1b-4). Sin valores hasta validar B1c.
    'huawei_olt' => [
        'host'            => env('OLT_HUAWEI_HOST', ''),
        'port'            => env('OLT_HUAWEI_PORT', 23),
        'username'        => env('OLT_HUAWEI_USER', ''),
        'password'        => env('OLT_HUAWEI_PASS', ''),
        'transport'       => env('OLT_HUAWEI_TRANSPORT', 'telnet'),
        'connect_timeout' => env('OLT_HUAWEI_TIMEOUT', 30),
    ],

    // PAC Facturama (CFDI 4.0, #117). Apagado y sin credenciales por defecto.
    'facturama' => [
        'enabled'        => env('FACTURAMA_ENABLED', false),
        'sandbox'        => env('FACTURAMA_SANDBOX', true),
        'user'           => env('FACTURAMA_USER', ''),
        'password'       => env('FACTURAMA_PASSWORD', ''),
        'expedition_zip' => env('FACTURAMA_EXPEDITION_ZIP', ''),
    ],

];
