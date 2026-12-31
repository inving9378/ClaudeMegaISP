<?php

namespace App\Modules\Addons\Roadmap\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un evento de actividad de un integrante (terminal, jarvis, cc, cowork, desarrollador, dueno)
 * para el registro de tiempos de la Torre. Model plano (no BaseModel: lo escriben comandos y
 * observers sin sesión de usuario). La tabla la crea F1a-1 (#4311).
 */
class ActividadEvento extends Model
{
    protected $table = 'actividad_eventos';

    protected $fillable = [
        'actor_tipo', 'actor_id', 'accion', 'roadmap_item_id', 'duracion_seg', 'ocurrido_at', 'meta',
    ];

    protected $casts = [
        'meta'        => 'array',
        'ocurrido_at' => 'datetime',
    ];
}
