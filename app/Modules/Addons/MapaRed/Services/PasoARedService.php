<?php

namespace App\Modules\Addons\MapaRed\Services;

use App\Modules\Addons\MapaRed\Models\MapaRedLayer;

/**
 * #1936 — paso de una capa de Proyectos a Red como servicio reutilizable. El controlador de clasificación
 * no se toca; #1930 lo amplía (validación, bloqueo). Pasa por Eloquent para que el listener de
 * `ModuleServiceProvider` deje el renglón en `mapared_historial`.
 */
class PasoARedService
{
    public const RED = 'network';
    public const PROYECTO = 'project';

    /** @return bool true si cambió algo (idempotente: una caja que ya está en Red no cambia). */
    public function pasarARed(MapaRedLayer|int $capa): bool
    {
        return $this->clasificar($capa, self::RED);
    }

    public function clasificar(MapaRedLayer|int $capa, string $clasificacion): bool
    {
        $capa = $capa instanceof MapaRedLayer ? $capa : MapaRedLayer::find($capa);
        if (! $capa || $capa->classification === $clasificacion) {
            return false;
        }
        $capa->classification = $clasificacion;
        $capa->save();

        return true;
    }
}
