<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Cifra un secreto en reposo con APP_KEY (#1684, H3 de #1606).
 *
 * Tolerante a lo legado: si el valor guardado aún está en texto plano (antes del backfill) lo
 * devuelve tal cual en vez de lanzar, así el cast puede ponerse antes de migrar los datos.
 * Idempotente: no re-cifra un valor que ya es un payload cifrado.
 */
class SecretoCifrado implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException $e) {
            return $value; // texto plano legado
        }
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return static::cifrar($value);
    }

    public static function cifrar($value)
    {
        if ($value === null || $value === '' || static::estaCifrado($value)) {
            return $value;
        }
        return Crypt::encryptString((string) $value);
    }

    public static function estaCifrado($value): bool
    {
        if (!is_string($value) || $value === '') {
            return false;
        }
        try {
            Crypt::decryptString($value);
            return true;
        } catch (DecryptException $e) {
            return false;
        }
    }
}
