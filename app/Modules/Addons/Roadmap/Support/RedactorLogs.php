<?php

namespace App\Modules\Addons\Roadmap\Support;

/**
 * Control 5.a-2 (#3458) — redacción CONSERVADORA de texto de logs antes de que llegue a un reporte.
 * Prefiere sobre-redactar a filtrar: contraseñas, tokens, Bearer, claves API, líneas de .env,
 * tarjetas/CLABE, correos, teléfonos e IPs.
 */
class RedactorLogs
{
    public const MARCA = '[REDACTADO]';

    public static function redactar(string $texto): string
    {
        $m = self::MARCA;
        $reglas = [
            '/\bBearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer ' . $m,
            // clave=valor / "clave": "valor" con nombre sensible (incluye líneas de .env)
            '/((?:pass(?:word)?|passwd|pwd|secret|token|api[_-]?key|apikey|auth|authorization|credential|private[_-]?key|[A-Z0-9_]*(?:KEY|SECRET|TOKEN|PASSWORD))["\']?\s*[:=]\s*)["\']?[^\s"\',;&}]+/i' => '$1' . $m,
            '/\bsk-[A-Za-z0-9_\-]{16,}/' => $m,
            '/\beyJ[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]*/' => $m,
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/' => $m,
            '/\b(?:\d[ -]?){16}\b/' => $m,
            '/\b\d{18}\b/' => $m,
            '/\b\d{1,3}(?:\.\d{1,3}){3}\b/' => $m,
            '/(?<![\w.])\+?\d[\d ()\-]{8,}\d(?![\w.])/' => $m,
        ];
        foreach ($reglas as $patron => $reemplazo) {
            $texto = preg_replace($patron, $reemplazo, $texto) ?? $texto;
        }

        return $texto;
    }
}
