<?php

namespace App\Modules\Addons\Talento\Models;

use Illuminate\Database\Eloquent\Model;

/** 2-dic-2026: un trayecto de un punto a otro de una persona (ver TrayectosService). */
class TalentoTrayecto extends Model
{
    protected $table = 'talento_trayectos';

    protected $fillable = [
        'user_id', 'colaborador_id', 'desde_tarea_id', 'hasta_tarea_id', 'inicio_at', 'fin_at', 'fin_motivo',
        'inicio_lat', 'inicio_lng', 'fin_lat', 'fin_lng',
    ];

    protected $casts = ['inicio_at' => 'datetime', 'fin_at' => 'datetime'];
}
