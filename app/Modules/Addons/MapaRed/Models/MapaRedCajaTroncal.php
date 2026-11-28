<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #2011 — una troncal = un cable en la caja, aunque entre por dos entradas (extremo a / b). */
class MapaRedCajaTroncal extends Model
{
    protected $table = 'mapared_caja_troncales';
    protected $fillable = ['layer_id', 'ruta_id', 'nombre'];
}
