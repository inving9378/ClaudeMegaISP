<?php

namespace App\Modules\Addons\MapaRed\Support;

use Illuminate\Support\Facades\DB;

/** #1649 — código corto aleatorio por caja (base32 Crockford sin I/L/O/U, mayúsculas). Nunca derivado del id. */
class CodigoCaja
{
    public const ALFABETO = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    public const LONGITUD = 8;

    public static function generar(): string
    {
        $codigo = '';
        for ($i = 0; $i < self::LONGITUD; $i++) {
            $codigo .= self::ALFABETO[random_int(0, 31)];
        }

        return $codigo;
    }

    /** Genera un código que no exista aún en mapared_layers (reintenta ante choque). */
    public static function generarUnico(int $intentos = 10): string
    {
        for ($i = 0; $i < $intentos; $i++) {
            $c = self::generar();
            if (! DB::table('mapared_layers')->where('codigo_qr', $c)->exists()) {
                return $c;
            }
        }
        throw new \RuntimeException('No se pudo generar un código de caja único.');
    }

    public static function esValido(?string $codigo): bool
    {
        return is_string($codigo) && preg_match('/^[' . self::ALFABETO . ']{' . self::LONGITUD . '}$/', $codigo) === 1;
    }
}
