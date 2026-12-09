<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedDrop;

/**
 * #2448 (fase 3 de #2427) — metros sugeridos de fibra por drop. SOLO CÁLCULO: no descuenta ni mueve existencias.
 * Sugerida = longitud_m + el mayor de (porcentaje × longitud_m, mínimo_m), con `config('inventario.holgura_drop')`.
 */
class MetrosSugeridosDropService
{
    public function sugerida(?float $longitudM): ?float
    {
        if ($longitudM === null) {
            return null;
        }
        $pct = (float) config('inventario.holgura_drop.porcentaje', 10);
        $min = (float) config('inventario.holgura_drop.minimo_m', 5);

        return round($longitudM + max($longitudM * $pct / 100, $min), 2);
    }

    public function paraDrop(MapaRedDrop $drop): ?float
    {
        return $this->sugerida($drop->longitud_m !== null ? (float) $drop->longitud_m : null);
    }
}
