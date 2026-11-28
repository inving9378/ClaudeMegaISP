<?php

namespace App\Modules\Addons\Roadmap\Services\Control;

use App\Services\Metricas\EntornoMetricas;
use App\Support\Entorno;

/** #2200 — ¿Control de desarrollo está disponible en esta instancia? (config/roadmap_control.php) */
final class PantallaControl
{
    public static function habilitada(): bool
    {
        $valor = config('roadmap_control.habilitado');
        if ($valor !== null && $valor !== '') {
            return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
        }

        // Prod corre con APP_ENV=local: basta una de las señales que ya usa el sistema.
        return ! (Entorno::esProduccion() || EntornoMetricas::esProduccion());
    }
}
