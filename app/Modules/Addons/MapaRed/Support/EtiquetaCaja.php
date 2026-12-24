<?php

namespace App\Modules\Addons\MapaRed\Support;

/**
 * #3366 — etiqueta visible «D03-Z02-C015» de una caja de clientes (fase 1 de #3301: solo presentación).
 * No es una clave ni se guarda: el código de puertos sigue siendo NomenclaturaCaja::codigo().
 */
final class EtiquetaCaja
{
    public static function formato(?int $distrito, ?int $zona, ?int $caja): string
    {
        return implode('-', [
            $distrito === null ? 'SIN-DISTRITO' : sprintf('D%02d', $distrito),
            $zona === null ? 'SIN-ZONA' : sprintf('Z%02d', $zona),
            $caja === null ? 'SIN-CAJA' : sprintf('C%03d', $caja),
        ]);
    }
}
