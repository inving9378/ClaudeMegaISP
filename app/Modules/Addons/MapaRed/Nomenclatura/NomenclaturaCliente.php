<?php

namespace App\Modules\Addons\MapaRed\Nomenclatura;

/**
 * #1621 — nomenclatura de cliente: <distrito><prefijo zona><zona><prefijo caja><caja><separador><puerto>.
 * Ejemplo genérico: S1Z25C2:3 = distrito S1, zona 25, caja 2, puerto 3 del splitter de la caja.
 * Función pura (sin BD): arma, descompone y valida. Prefijos y separador configurables.
 */
class NomenclaturaCliente
{
    public function __construct(
        private string $prefijoZona = 'Z',
        private string $prefijoCaja = 'C',
        private string $separador = ':',
    ) {
    }

    /** Arma la nomenclatura desde sus partes. */
    public function armar(string $distrito, int|string $zona, int|string $caja, int|string $puerto): string
    {
        return $distrito . $this->prefijoZona . $zona . $this->prefijoCaja . $caja . $this->separador . $puerto;
    }

    /**
     * Descompone un texto. Devuelve [distrito, zona, caja, puerto] (zona/caja/puerto enteros) o null si el
     * formato no es válido.
     */
    public function descomponer(string $texto): ?array
    {
        $re = '/^([A-Za-z0-9]+?)' . preg_quote($this->prefijoZona, '/') . '(\d+)'
            . preg_quote($this->prefijoCaja, '/') . '(\d+)' . preg_quote($this->separador, '/') . '(\d+)$/';
        if (! preg_match($re, trim($texto), $m)) {
            return null;
        }

        return ['distrito' => $m[1], 'zona' => (int) $m[2], 'caja' => (int) $m[3], 'puerto' => (int) $m[4]];
    }

    public function esValida(string $texto): bool
    {
        return $this->descomponer($texto) !== null;
    }

    /** Puerto dentro de 1..razón. Si la razón no se conoce (null o <1) no se puede afirmar nada → true. */
    public function puertoDentroDeRazon(int $puerto, ?int $razon): bool
    {
        if ($puerto < 1) {
            return false;
        }

        return $razon === null || $razon < 1 || $puerto <= $razon;
    }
}
