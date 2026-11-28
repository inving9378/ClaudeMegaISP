<?php

namespace App\Modules\Addons\MapaRed\Support;

/** #1696 — regla de la caja violada (destino ocupado, capacidad excedida…). El controlador la responde con 422 (o el código dado). */
class ConflictoCaja extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly int $http = 422)
    {
        parent::__construct($mensaje);
    }
}
