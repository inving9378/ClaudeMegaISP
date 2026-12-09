<?php

namespace App\Modules\Addons\Inventario\Models;

use Illuminate\Database\Eloquent\Model;

/** #2540 — un par clave/valor de un artículo (p. ej. «Color: negro»). */
class InventoryItemCaracteristica extends Model
{
    protected $table = 'inventory_item_caracteristicas';

    protected $fillable = ['inventory_item_id', 'clave', 'valor', 'orden'];

    protected $casts = ['orden' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (self $c) {
            $c->created_by = auth()->id();
            $c->updated_by = auth()->id();
        });
        static::updating(function (self $c) {
            $c->updated_by = auth()->id();
        });
    }
}
