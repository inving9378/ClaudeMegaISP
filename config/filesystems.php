<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DRIVER', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
        ],

        'seed' => [
            'driver' => 'local',
            'root' => storage_path('seed'),
        ],

        // #9991163 — Adjuntos del roadmap (maquetas, capturas, PDFs). FUERA de public/ y con ruta
        // ABSOLUTA del checkout principal (no storage_path(): cada worktree del circuito tiene su
        // propio storage/, y la terminal debe leer el MISMO archivo que subió Irving desde la Torre).
        'roadmap_adjuntos' => [
            'driver' => 'local',
            'root'   => env('CIRCUITO_ADJUNTOS_DIR', '/var/www/megaisp/storage/app/roadmap/adjuntos'),
            'throw'  => false,
        ],

        // #1732 — fotos sensibles: fuera de public/, solo se sirven por rutas con permiso (FotosPrivadasService).
        'fotos_privadas' => [
            'driver' => 'local',
            'root'   => storage_path('app/private/fotos'),
            'throw'  => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
        ],

        'fleet_documents' => [
            'driver'     => 'local',
            'root'       => storage_path('app/public/fleet_documents'),
            'url'        => env('APP_URL').'/storage/fleet_documents',
            'visibility' => 'public',
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
