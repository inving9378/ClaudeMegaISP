<?php

namespace App\Modules\Addons\MapaRed\Support;

/** #1680 — error de validación del plan de entradas al ODF (409 = choque de puertos, 422 = datos inválidos). */
class EntradasOdfPlanException extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly int $estado = 422)
    {
        parent::__construct($mensaje, $estado);
    }
}
