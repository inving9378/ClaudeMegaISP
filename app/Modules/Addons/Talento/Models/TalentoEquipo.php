<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

/**
 * Equipo fijo de un área (item #1200, Fase E2): por ejemplo, una cuadrilla de planta externa.
 * Sus integrantes viven en talento_equipo_miembros con fecha de entrada y de salida.
 *
 * Nunca se borra: se desactiva con active=0, lo que cierra las membresías abiertas.
 */
class TalentoEquipo extends BaseModel
{
    protected $table = 'talento_equipos';

    protected $fillable = ['talento_area_id', 'nombre', 'active', 'created_by', 'updated_by'];

    protected $casts = [
        'active'          => 'boolean',
        'talento_area_id' => 'integer',
    ];

    public function area()
    {
        return $this->belongsTo(TalentoArea::class, 'talento_area_id');
    }

    public function miembros()
    {
        return $this->hasMany(TalentoEquipoMiembro::class, 'talento_equipo_id');
    }

    /** Membresías abiertas: los integrantes de hoy. */
    public function miembrosActuales()
    {
        return $this->miembros()->whereNull('hasta');
    }

    public function scopeActivos($query)
    {
        return $query->where('active', true);
    }
}
