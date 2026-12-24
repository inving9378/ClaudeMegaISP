<?php

namespace App\Modules\Addons\MapaRed\Support;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;
use App\Modules\Addons\MapaRed\Models\MapaRedLayerRoute;
use App\Modules\Addons\MapaRed\Models\MapaRedModeloCaja;
use Illuminate\Validation\ValidationException;

/**
 * #3275 (F1 de #3250) — único punto que dice cuántas entradas tiene una caja (las entradas son de la caja, no de la
 * charola) y que impide repetir un número dentro de ella. Contrato: docs/mapared/entradas-fijas-caja.md.
 */
class NumeroEntradas
{
    public const POR_DEFECTO = 6;

    public const CAJAS = ['service_box', 'junction_box'];

    /**
     * El mayor entre las del modelo (o 6), `mapared_layers.inputs` y el número más alto usado: así se ven 1..N sin
     * filas vacías. No escribe nada.
     *
     * @param iterable<int|string|null> $usadas números de las entradas con cable (ya leídos por quien llama).
     */
    public static function deCaja(MapaRedLayer $caja, iterable $usadas): int
    {
        $delModelo = $caja->modelo_caja_id
            ? MapaRedModeloCaja::whereKey($caja->modelo_caja_id)->value('entradas')
            : null;

        return max((int) ($delModelo ?: self::POR_DEFECTO), (int) $caja->inputs, (int) collect($usadas)->max());
    }

    /**
     * 422 si algún número ya está usado en la caja o viene dos veces. Solo cajas; sitios y gabinetes no cambian.
     * Llamarlo dentro de la transacción que crea la entrada: bloquea la caja para que dos altas no tomen el mismo.
     */
    public static function exigirLibres(MapaRedLayer $caja, array $numeros): void
    {
        $numeros = array_map('intval', array_filter($numeros, fn ($n) => $n !== null && $n !== ''));
        if (! $numeros || ! in_array($caja->dialog, self::CAJAS, true)) {
            return;
        }
        MapaRedLayer::whereKey($caja->id)->lockForUpdate()->value('id');
        $repetidos = array_unique(array_merge(
            array_diff_assoc($numeros, array_unique($numeros)),
            MapaRedLayerRoute::where('layer_id', $caja->id)->whereIn('input', $numeros)->pluck('input')->map(fn ($n) => (int) $n)->all(),
        ));
        if ($repetidos) {
            sort($repetidos);
            throw ValidationException::withMessages([
                'inputs' => 'La caja ya tiene la entrada ' . implode(', ', $repetidos) . ': el número no se puede repetir.',
            ]);
        }
    }
}
