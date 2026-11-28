<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Item #1399 — marca del catálogo de equipos. */
class MapaRedEquipoMarca extends Model
{
    protected $table = 'mapared_equipo_marcas';

    protected $fillable = ['nombre', 'logo', 'activa'];

    protected $casts = ['activa' => 'boolean'];
}
