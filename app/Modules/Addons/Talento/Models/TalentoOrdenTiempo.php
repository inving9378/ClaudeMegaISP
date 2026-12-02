<?php

namespace App\Modules\Addons\Talento\Models;

use Illuminate\Database\Eloquent\Model;

/** 2-dic-2026: un tramo en que una persona estuvo trabajando una orden (ver TiemposOrdenService). */
class TalentoOrdenTiempo extends Model
{
    protected $table = 'talento_orden_tiempos';

    protected $fillable = ['tarea_id', 'user_id', 'inicio_at', 'fin_at', 'fin_motivo'];

    protected $casts = ['inicio_at' => 'datetime', 'fin_at' => 'datetime'];
}
