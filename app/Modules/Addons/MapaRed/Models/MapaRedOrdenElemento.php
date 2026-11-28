<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Item #1305 — vínculo orden (tasks | talento_work_orders) ↔ elemento de mapa (layer | cable)
 * para convertirlo a red principal. `activo_key` es columna generada (unicidad del vínculo vigente).
 */
class MapaRedOrdenElemento extends Model
{
    public const ORDEN_TIPOS = ['task', 'talento_work_order'];
    public const ELEMENTO_TIPOS = ['layer', 'cable'];
    public const ESTADOS = ['vinculado', 'convertido', 'revertido'];

    protected $table = 'mapared_orden_elementos';

    protected $fillable = [
        'orden_tipo',
        'orden_id',
        'elemento_tipo',
        'elemento_id',
        'estado',
        'convertido_por',
        'convertido_at',
        'estado_previo',
    ];

    protected $casts = [
        'estado_previo' => 'array',
        'convertido_at' => 'datetime',
    ];

    public function scopeVigentes($query)
    {
        return $query->where('estado', '!=', 'revertido');
    }
}
