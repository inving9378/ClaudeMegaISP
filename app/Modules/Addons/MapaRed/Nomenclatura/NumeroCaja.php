<?php

namespace App\Modules\Addons\MapaRed\Nomenclatura;

/**
 * #1625 (cajas F-A de #1622) — reconocedor del número de caja por zona: <distrito opcional><prefijo zona><zona>
 * <prefijo caja><caja>. Ejemplo genérico: «Z25C2» o «S1Z25C2» = caja 2 de la zona 25. Función pura (sin BD).
 * Prefijos configurables, coherentes con NomenclaturaCliente (#1621) y las zonas PON (#1615).
 */
class NumeroCaja
{
    public function __construct(
        private string $prefijoZona = 'Z',
        private string $prefijoCaja = 'C',
    ) {
    }

    /** @return array{distrito: string, zona: int, caja: int}|null  null si el nombre no sigue el patrón. */
    public function reconocer(?string $nombre): ?array
    {
        $re = '/^([A-Za-z0-9]*?)' . preg_quote($this->prefijoZona, '/') . '(\d+)'
            . preg_quote($this->prefijoCaja, '/') . '(\d+)$/i';
        if (! preg_match($re, trim((string) $nombre), $m)) {
            return null;
        }

        return ['distrito' => strtoupper($m[1]), 'zona' => (int) $m[2], 'caja' => (int) $m[3]];
    }

    /**
     * Agrupa [id => nombre] y devuelve los números repetidos dentro de la misma zona (mismo distrito y zona).
     * @param array<int, ?string> $nombres
     * @return array<string, int[]>  clave «DISTRITO|zona|caja» => ids (solo grupos de 2 o más)
     */
    public function repetidos(array $nombres): array
    {
        $grupos = [];
        foreach ($nombres as $id => $nombre) {
            $p = $this->reconocer($nombre);
            if ($p !== null) {
                $grupos["{$p['distrito']}|{$p['zona']}|{$p['caja']}"][] = $id;
            }
        }

        return array_filter($grupos, fn ($ids) => count($ids) > 1);
    }
}
