<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** #2785 — renglón inmutable de cambios de una raqueta (sin updated_at). */
class MapaRedRaquetaHistorial extends Model
{
    const UPDATED_AT = null;

    protected $table = 'mapared_raqueta_historial';

    protected $fillable = ['raqueta_id', 'cable_id', 'accion', 'posicion_m_anterior', 'largo_m_anterior',
        'posicion_m_nueva', 'largo_m_nueva', 'nota', 'usuario_id'];

    public function raqueta(): BelongsTo
    {
        return $this->belongsTo(MapaRedRaqueta::class, 'raqueta_id');
    }
}
