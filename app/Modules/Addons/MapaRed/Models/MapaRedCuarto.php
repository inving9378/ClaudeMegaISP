<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1332 — cuarto de un site (tamaño en el lienzo, escala y holgura). Ver la migración. */
class MapaRedCuarto extends Model
{
    protected $table = 'mapared_cuartos';

    protected $fillable = ['layer_id', 'ancho_px', 'alto_px', 'metros_por_px', 'holgura_m'];

    protected $casts = [
        'ancho_px' => 'integer',
        'alto_px' => 'integer',
        'metros_por_px' => 'float',
        'holgura_m' => 'float',
    ];
}
