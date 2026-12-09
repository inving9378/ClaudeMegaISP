<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

/**
 * Renglón del checklist de materiales de una orden (item #1200), copiado de la plantilla al
 * crearla. Marcarlo (checked/checked_at/checked_by) es la Fase D (#1202). Con inventory_item_id el
 * material se cuenta por pieza y se descuenta de la custodia al validarse la orden (custodia_*).
 */
class TalentoWorkOrderChecklistItem extends BaseModel
{
    protected $table = 'talento_work_order_checklist_items';

    protected $fillable = ['tarea_id', 'label', 'cantidad', 'unidad', 'inventory_item_id', 'cantidad_usada', 'sort_order', 'checked', 'checked_at', 'checked_by'];

    protected $casts = [
        'tarea_id'   => 'integer',
        'cantidad'   => 'float',
        'cantidad_usada' => 'float',
        'sort_order' => 'integer',
        'checked'    => 'boolean',
        'checked_at' => 'datetime',
        'inventory_item_id'      => 'integer',
        'custodia_descontada'    => 'integer',
        'custodia_faltante'      => 'integer',
        'custodia_user_id'       => 'integer',
        'custodia_movimiento_id' => 'integer',
        'custodia_at'            => 'datetime',
        'consumo_sugerido'       => 'float',
        'consumo_sin_medir'      => 'boolean',
    ];
}
