<?php

namespace App\Modules\Addons\FirmaElectronica\Events;

/** Se emite cuando TODOS los participantes firmaron una solicitud (item #566). Los consumidores se enganchan aquí. */
class FirmaSolicitudCompletada
{
    public function __construct(public int $solicitudId) {}
}
