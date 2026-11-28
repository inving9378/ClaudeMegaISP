<?php

namespace App\Modules\Addons\GestionRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Resultado de un comando de lectura contra una OLT (#1681). */
class OltLectura extends Model
{
    protected $table = 'olt_lecturas';

    protected $fillable = ['olt_id', 'comando', 'salida', 'estado', 'error', 'leida_at'];

    protected $casts = ['leida_at' => 'datetime'];
}
