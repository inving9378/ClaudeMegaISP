<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use Illuminate\Validation\ValidationException;

/**
 * #2202 — rechaza textos con secretos o datos personales antes de guardarlos. No enmascara ni repite
 * lo encontrado: solo dice de qué tipo es. Es una red por patrones, no una garantía.
 */
class FiltroTextoSensible
{
    private const PATRONES = [
        'una llave privada'            => '/-----BEGIN [A-Z ]*PRIVATE KEY/',
        'un token de acceso'           => '/(?:\b(?:sk|rk|pk)[-_][A-Za-z0-9_-]{16,}|\bgh[pousr]_[A-Za-z0-9]{16,}|\bgithub_pat_\w{20,}|\bglpat-[\w-]{16,}|\bxox[abprs]-[\w-]{10,}|\bAKIA[0-9A-Z]{16}\b|\bAIza[\w-]{30,}|\beyJ[\w-]{8,}\.[\w-]{8,}\.[\w-]{8,}|\bbearer\s+(?=[\w.~+\/=-]*\d)[\w.~+\/=-]{16,})/i',
        'una contraseña o llave'       => '/(?:contrase(?:ñ|n)a|password|passwd|\bpwd|\bclave|token|secret(?:o)?|api[ _-]?key)["\']?\s*(?:=>|[:=])\s*["\']?(?![<{\[*])[^\s"\']{4,}/iu',
        'una dirección con credenciales' => '#\b[a-z][a-z0-9+.-]*://[^\s/:@]+:[^\s/@]+@#i',
        // Cadena larga con mayúsculas, minúsculas y dígitos; un hash de commit (solo minúsculas) pasa.
        'una llave o token'            => '/(?<![\w+=-])(?=[\w+=-]*[a-z])(?=[\w+=-]*[A-Z])(?=[\w+=-]*\d)[\w+=-]{32,}/',
        'un correo electrónico'        => '/[\w.+-]+@[\w-]+(?:\.[\w-]+)*\.[a-z]{2,}/iu',
        'un teléfono'                  => '/(?<![\w-])(?:\+?52[ -]?)?(?:\d{10}|\d{2}[ -]\d{4}[ -]\d{4}|\d{3}[ -]\d{3}[ -]\d{4})(?![\w-])/',
        'una CURP'                     => '/\b[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d\b/i',
        'un RFC'                       => '/(?<![\w&Ñ])[A-ZÑ&]{3,4}\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])[A-Z0-9]{3}(?![\w&Ñ])/u',
    ];

    /** Qué tipo de dato sensible trae el texto, o null. */
    public function detectar(?string $texto): ?string
    {
        if ($texto === null || $texto === '') {
            return null;
        }
        foreach (self::PATRONES as $tipo => $patron) {
            // Un texto que el patrón no puede leer (codificación rota) no se da por limpio.
            if (preg_match($patron, $texto) !== 0) {
                return $tipo;
            }
        }
        if (preg_match_all('/(?<![\w-])(?:\d[ -]?){12,18}\d(?![\w-])/', $texto, $m)) {
            foreach ($m[0] as $numero) {
                if ($this->luhn(preg_replace('/\D/', '', $numero))) {
                    return 'un número de tarjeta';
                }
            }
        }

        return null;
    }

    /** @param array<string, ?string> $campos campo => texto */
    public function exigirLimpio(array $campos): void
    {
        $errores = [];
        foreach ($campos as $campo => $texto) {
            if ($tipo = $this->detectar($texto)) {
                $errores[$campo] = "El texto parece contener {$tipo}. Quítelo: aquí no se guardan secretos ni datos personales.";
            }
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function luhn(string $digitos): bool
    {
        $suma = 0;
        foreach (str_split(strrev($digitos)) as $i => $d) {
            $n = (int) $d * ($i % 2 ? 2 : 1);
            $suma += $n > 9 ? $n - 9 : $n;
        }

        return $suma % 10 === 0;
    }
}
