<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #1696 — gemelo PHP de `nomenclatura()` en helper/cajaServicio.js. D1 (distrito = site) Z25 (zona = puerto PON)
 * C2 (caja) :3 (salida). Cascada con PUNTO, confirmado por Irving en S0 (#1695): [6, 1] → «D1Z25C2:6.1».
 * Es la ÚNICA función PHP que arma el código; si el formato cambia se toca aquí y en la JS.
 */
final class NomenclaturaCaja
{
    /** @param int|string|array<int|string> $salidas */
    public static function codigo(int|string $distrito, int|string $zona, int|string $caja, int|string|array $salidas = []): string
    {
        $base = "D{$distrito}Z{$zona}C{$caja}";
        $lista = array_values(array_filter((array) $salidas, fn ($s) => $s !== null && $s !== ''));

        return $lista ? $base.':'.implode('.', $lista) : $base;
    }

    /**
     * #2072 — lee la clave de caja de una nomenclatura o nombre (ignora «:puerto», espacios y guiones).
     * Formato actual `D<d>Z<z>C<c>` (D opcional; `W` en lugar de `Z` = normalización agresiva) → clave «Z<z>C<c>».
     * Formato antiguo `<letras><n>C<c>` → clave «<letras><n>C<c>», sin distrito.
     *
     * @return array{0:?string,1:?string,2:bool} [distrito, clave, agresiva]; clave null = no se reconoce
     */
    public static function leer(?string $texto): array
    {
        $norm = self::normalizar($texto);
        if (preg_match('/^(?:D(\d+))?([ZW])(\d+)C(\d+)$/', $norm, $m)) {
            return [$m[1] !== '' ? $m[1] : null, 'Z'.(int) $m[3].'C'.(int) $m[4], $m[2] === 'W'];
        }

        return [null, self::claveAntigua($texto), false];
    }

    /** Clave del formato antiguo (letras distintas de Z/W + número + C + número) o null. */
    public static function claveAntigua(?string $texto): ?string
    {
        if (! preg_match('/^(\p{Lu}+)(\d+)C(\d+)$/u', self::normalizar($texto), $m) || $m[1] === 'Z' || $m[1] === 'W') {
            return null;
        }

        return $m[1].(int) $m[2].'C'.(int) $m[3];
    }

    private static function normalizar(?string $texto): string
    {
        return (string) preg_replace('/[\s\-_]+/', '', mb_strtoupper(trim(explode(':', (string) $texto)[0])));
    }
}
