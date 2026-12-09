<?php

namespace App\Modules\Core\Clientes\Services;

use Illuminate\Validation\ValidationException;

/** #2331 — el puerto elegido no se puede asignar: el alta guarda al cliente y avisa. */
class PuertoNoDisponible extends ValidationException
{
}
