<?php

namespace App\Modules\Addons\MapaRed\Services;

use RuntimeException;

/** #1930 — el cambio de clasificación no procede (valor inválido o caja con clientes). El controlador responde 422. */
class ClasificacionInvalidaException extends RuntimeException
{
}
