<?php

namespace App\Modules\Addons\Subastas\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Aviso del martillero difundido a todas las pantallas de la sala.
 * `venceEn` es la hora de fin calculada por el servidor (timestamp Unix);
 * null cuando el aviso se cancela porque entró una puja.
 */
class AvisoMartillero
{
    use Dispatchable;

    public function __construct(
        public int $loteId,
        public string $aviso,
        public ?int $venceEn,
        public int $segundos
    ) {
    }
}
