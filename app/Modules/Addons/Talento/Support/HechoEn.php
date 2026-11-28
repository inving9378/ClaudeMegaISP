<?php

namespace App\Modules\Addons\Talento\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Hora en que el técnico hizo algo sin señal (23-nov-2026). La app guarda lo que se hace sin conexión y lo sube
 * después con la cabecera X-Hecho-En (ISO 8601, hora del teléfono). Vale si es de los últimos días y no es del
 * futuro; si apenas difiere de ahora, no cuenta (se usa la hora del servidor).
 */
final class HechoEn
{
    public const CABECERA = 'X-Hecho-En';

    private const DIAS_ATRAS = 3;

    public static function de(Request $request): ?Carbon
    {
        $valor = $request->header(self::CABECERA);
        if (! is_string($valor) || $valor === '') {
            return null;
        }
        try {
            $cuando = Carbon::parse($valor)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
        $ahora = now();
        if ($cuando->gt($ahora->copy()->addMinutes(5)) || $cuando->lt($ahora->copy()->subDays(self::DIAS_ATRAS))) {
            return null;
        }

        return abs($ahora->diffInSeconds($cuando)) < 60 ? null : $cuando;
    }
}
