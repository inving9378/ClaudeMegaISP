<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1398 — ruta persistida de un cable por las rejillas (para M-S4 y M-S6). Ver la migración. */
class MapaRedRutaRejilla extends Model
{
    protected $table = 'mapared_rutas_rejilla';

    protected $fillable = ['layer_id', 'connection_id', 'entrada_id', 'desde', 'hasta', 'rejillas', 'puntos', 'largo_px',
        'punto_entrada', 'punto_salida', 'desde_rack', 'hasta_rack', 'largo_cm', 'suelto_ini_cm', 'suelto_fin_cm', 'pendiente', 'aviso', 'manual', 'tramos_fuera'];

    protected $casts = ['desde' => 'array', 'hasta' => 'array', 'rejillas' => 'array', 'puntos' => 'array', 'largo_px' => 'integer',
        'punto_entrada' => 'array', 'punto_salida' => 'array', 'desde_rack' => 'array', 'hasta_rack' => 'array', 'pendiente' => 'boolean', 'manual' => 'boolean', 'tramos_fuera' => 'integer'];
}
