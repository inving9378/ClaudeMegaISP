<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1398 — rejilla (canalización) de un site: trazo ortogonal de puntos. Ver la migración. */
class MapaRedRejilla extends Model
{
    protected $table = 'mapared_rejillas';

    protected $fillable = ['layer_id', 'nombre', 'puntos', 'ancho_px', 'tramos', 'ancho_cm', 'capacidad', 'notas'];

    protected $casts = ['puntos' => 'array', 'ancho_px' => 'integer', 'tramos' => 'array', 'ancho_cm' => 'integer', 'capacidad' => 'integer'];
}
