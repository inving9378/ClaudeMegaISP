<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

/**
 * Área de trabajo de Talento (item #1200, Fase E1): «Planta externa» y las que vengan. Tiene un
 * supervisor (un colaborador), sus colaboradores, sus tipos de orden y, desde E2, sus equipos fijos.
 *
 * Nunca se borra: se desactiva con active=0.
 */
class TalentoArea extends BaseModel
{
    protected $table = 'talento_areas';

    /** Área genérica que siembra la migración. */
    public const PLANTA_EXTERNA = 'Planta externa';

    protected $fillable = ['nombre', 'supervisor_colaborador_id', 'active', 'created_by', 'updated_by'];

    protected $casts = [
        'active'                    => 'boolean',
        'supervisor_colaborador_id' => 'integer',
    ];

    public function supervisor()
    {
        return $this->belongsTo(TalentoColaborador::class, 'supervisor_colaborador_id');
    }

    public function colaboradores()
    {
        return $this->hasMany(TalentoColaborador::class, 'talento_area_id');
    }

    public function tipos()
    {
        return $this->hasMany(TalentoWorkOrderType::class, 'talento_area_id');
    }

    /** Equipos fijos del área (Fase E2). */
    public function equipos()
    {
        return $this->hasMany(TalentoEquipo::class, 'talento_area_id');
    }

    public function scopeActivas($query)
    {
        return $query->where('active', true);
    }
}
