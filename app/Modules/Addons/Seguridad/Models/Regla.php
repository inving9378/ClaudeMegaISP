<?php

namespace App\Modules\Addons\Seguridad\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Regla automática. Por servicio (voip, ssh, web): bloquear `duracion_seg` a la IP que junte
 * `umbral` intentos fallidos en `ventana_seg`. «reincidentes»: bloqueo permanente a la IP que
 * fue bloqueada `umbral` veces en `ventana_seg`.
 */
class Regla extends Model
{
    public const REINCIDENTES = 'reincidentes';

    protected $table = 'seguridad_reglas';

    protected $fillable = ['clave', 'activa', 'umbral', 'ventana_seg', 'duracion_seg', 'actualizado_por'];

    protected $casts = [
        'activa'       => 'boolean',
        'umbral'       => 'integer',
        'ventana_seg'  => 'integer',
        'duracion_seg' => 'integer',
    ];
}
