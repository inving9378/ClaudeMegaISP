<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * #3298 — una lectura de potencia de llegada de un hilo en una caja de empalme. Solo se agregan, no se editan.
 */
class MapaRedPotenciaHilo extends Model
{
    protected $table = 'mapared_fiber_power_readings';

    protected $fillable = ['layer_id', 'fiber_id', 'entrada_id', 'dbm', 'medido_at', 'medido_por', 'user_id', 'nota', 'orden_id'];

    protected $casts = ['dbm' => 'float', 'medido_at' => 'datetime'];
}
