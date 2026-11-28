<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1438 (M-S8 F1) — hilo asignado al puerto trasero de un equipo (planeado|instalado). */
class MapaRedAsignacionHilo extends Model
{
    protected $table = 'mapared_asignaciones_hilo';

    public const ESTADOS = ['planeado', 'instalado'];

    protected $fillable = ['layer_id', 'entrada_id', 'cable_id', 'hilo_id', 'device_port_id', 'ruta_connection_id',
        'largo_px', 'estado', 'marcada_por', 'marcada_en', 'nota', 'perdida_fusion_db'];

    protected $casts = ['marcada_en' => 'datetime'];
}
