<?php

namespace App\Modules\Addons\Talento\Services;

use App\Modules\Addons\Talento\Models\TalentoRecorrido;
use App\Modules\Addons\Talento\Support\TrazaRecorrido;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ruta grabada desde la app (23-nov-2026, #1313). El teléfono graba desde que el técnico toca «Iniciar
 * recorrido» (aunque la pantalla esté apagada) y manda los puntos por tandas; sin señal se guardan y suben
 * después. Con todos los puntos de la carpeta se recalcula lo mismo que con un archivo de Geo Tracker (línea
 * simplificada, distancia, área y horas) más las paradas: más de 4 minutos a menos de 30 m.
 */
class GrabacionRecorridoService
{
    public const MAX_PUNTOS_POR_ENVIO = 5000;

    private const DIAS_ATRAS = 7;

    /**
     * @param  array<int, array>  $puntos  [[lat, lng, t (segundos unix), precisión en m?], …]
     * @return array{recibidos: int, guardados: int}
     */
    public function agregar(TalentoRecorrido $carpeta, array $puntos, bool $grabando): array
    {
        $ahora = time();
        $precisionMax = (int) config('talento.recorridos.precision_max_m', 50);
        $filas = [];
        foreach ($puntos as $p) {
            if (! is_array($p) || count($p) < 3 || ! is_numeric($p[0]) || ! is_numeric($p[1]) || ! is_numeric($p[2])) {
                continue;
            }
            [$lat, $lng, $t] = [(float) $p[0], (float) $p[1], (int) $p[2]];
            $precision = isset($p[3]) && is_numeric($p[3]) ? (int) round((float) $p[3]) : null;
            if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0.0 && $lng == 0.0)
                || $t < $ahora - self::DIAS_ATRAS * 86400 || $t > $ahora + 300
                || ($precision !== null && $precision > $precisionMax)) {
                continue;
            }
            $filas[$t] = ['recorrido_id' => $carpeta->id, 'lat' => round($lat, 7), 'lng' => round($lng, 7), 'precision_m' => $precision, 't' => $t];
        }

        $guardados = 0;
        foreach (array_chunk(array_values($filas), 500) as $lote) {
            $guardados += DB::table('talento_recorrido_puntos')->insertOrIgnore($lote);
        }
        $this->recalcular($carpeta, $grabando);

        return ['recibidos' => count($puntos), 'guardados' => $guardados];
    }

    public function recalcular(TalentoRecorrido $carpeta, bool $grabando): void
    {
        $puntos = DB::table('talento_recorrido_puntos')->where('recorrido_id', $carpeta->id)->orderBy('t')
            ->get(['lat', 'lng', 't'])
            ->map(fn ($p) => [(float) $p->lat, (float) $p->lng, (int) $p->t])
            ->all();
        $tolerancia = (float) (config('talento.recorridos.simplificar_m')[$carpeta->modo] ?? 3);
        $linea = count($puntos) >= 2 ? TrazaRecorrido::simplificar($puntos, $tolerancia) : [];
        $primero = $puntos ? Carbon::createFromTimestamp($puntos[0][2]) : null;

        $carpeta->fill([
            'puntos_total' => count($puntos),
            'puntos'       => count($puntos),
            'geometria'    => $linea ?: null,
            // Sobre la línea simplificada: el temblor del GPS estando parado no suma metros.
            'distancia_m'  => (int) round(TrazaRecorrido::distancia($linea)),
            'bbox'         => TrazaRecorrido::bbox($puntos),
            'paradas'      => TrazaRecorrido::paradas(
                $puntos,
                (float) config('talento.recorridos.parada_radio_m', 30),
                (int) config('talento.recorridos.parada_min_s', 240),
            ),
            'grabacion'    => $grabando ? 'grabando' : 'terminada',
            'iniciado_at'  => $primero && (! $carpeta->iniciado_at || $primero->lt($carpeta->iniciado_at)) ? $primero : $carpeta->iniciado_at,
            'terminado_at' => ! $grabando && $puntos ? Carbon::createFromTimestamp(end($puntos)[2]) : $carpeta->terminado_at,
        ])->save();
    }
}
