<?php

namespace App\Services\Fotos;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * #1732 (F1) — punto único para las fotos que NO deben servirse sin iniciar sesión.
 *
 * El disco `fotos_privadas` vive fuera de public/: ningún enlace /storage lo alcanza, solo las rutas
 * con permiso que llaman a `responder()`. Cada acceso queda en activity_log (log_name='fotos').
 * Las fotos viejas siguen en el disco `public` hasta que `fotos:copiar-a-privado --apply` las copie;
 * `responder()` las sirve igual, pero ya detrás de sesión y permiso.
 */
class FotosPrivadasService
{
    public const DISCO = 'fotos_privadas';

    public function disco(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(self::DISCO);
    }

    /** Sirve el archivo (disco indicado, o el privado y luego el público si es una foto vieja) y registra el acceso. */
    public function responder(string $origen, string $path, string $disco = self::DISCO, array $contexto = []): Response
    {
        $path = ltrim($path, '/');
        abort_if($path === '' || str_contains($path, '..'), 404);

        if (! Storage::disk($disco)->exists($path)) {
            // Foto vieja que aún no se copia: el mismo path en el disco público.
            abort_unless($disco === self::DISCO && Storage::disk('public')->exists($path), 404, 'Archivo no encontrado.');
            $disco = 'public';
        }

        $this->registrarAcceso($origen, $path, $disco, $contexto);

        return Storage::disk($disco)->response($path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    public function registrarAcceso(string $origen, string $path, string $disco, array $contexto = []): void
    {
        $actividad = activity('fotos');
        if (auth()->check()) {
            $actividad->causedBy(auth()->user());
        }
        $actividad->withProperties($contexto + ['origen' => $origen, 'path' => $path, 'disco' => $disco])
            ->log('Acceso a foto');
    }
}
