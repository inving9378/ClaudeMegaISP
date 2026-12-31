<?php

namespace App\Modules\Addons\Vendedores\Controllers\Vendors;

use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * #3847: valida el rango startDate/endDate (Y-m-d) de las estadísticas de Vendedores.
 * Fecha inválida o rango invertido responde 422 JSON en vez de un error 500.
 */
trait ValidaRangoFechas
{
    private function validarRangoFechas($startDate, $endDate): void
    {
        $errores = [];
        $inicio = $this->fechaYmd($startDate);
        $fin = $this->fechaYmd($endDate);

        if (! $inicio) {
            $errores['startDate'] = ['La fecha de inicio no es válida; usa el formato AAAA-MM-DD.'];
        }
        if (! $fin) {
            $errores['endDate'] = ['La fecha de fin no es válida; usa el formato AAAA-MM-DD.'];
        }
        if ($inicio && $fin && $inicio->gt($fin)) {
            $errores['endDate'] = ['La fecha de fin no puede ser anterior a la fecha de inicio.'];
        }

        if ($errores) {
            throw new HttpResponseException(response()->json([
                'message' => 'Rango de fechas inválido.',
                'errors' => $errores,
            ], 422));
        }
    }

    private function fechaYmd($valor): ?Carbon
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        $fecha = Carbon::createFromFormat('!Y-m-d', $valor);

        return $fecha && $fecha->format('Y-m-d') === $valor ? $fecha : null;
    }
}
