<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

/**
 * Membresía de un colaborador en un equipo (item #1200, Fase E2). `hasta` NULL = sigue en el
 * equipo. Quitarlo cierra la membresía; nunca se borra la fila.
 */
class TalentoEquipoMiembro extends BaseModel
{
    protected $table = 'talento_equipo_miembros';

    protected $fillable = ['talento_equipo_id', 'talento_colaborador_id', 'desde', 'hasta', 'agregado_por', 'quitado_por'];

    protected $casts = [
        'desde'                  => 'datetime',
        'hasta'                  => 'datetime',
        'talento_equipo_id'      => 'integer',
        'talento_colaborador_id' => 'integer',
    ];

    public function equipo()
    {
        return $this->belongsTo(TalentoEquipo::class, 'talento_equipo_id');
    }

    public function colaborador()
    {
        return $this->belongsTo(TalentoColaborador::class, 'talento_colaborador_id');
    }
}
