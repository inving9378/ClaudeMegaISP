<?php

namespace App\Modules\Addons\Talento\Models;

use Illuminate\Database\Eloquent\Model;

/** Calificación de 1 a 5 que el supervisor le da a una orden al validarla (18-nov-2026). */
class TalentoCalificacionTrabajo extends Model
{
    protected $table = 'talento_calificaciones_trabajo';

    protected $fillable = ['tarea_id', 'colaborador_id', 'calificacion', 'calificado_por'];

    protected $casts = ['calificacion' => 'integer'];
}
