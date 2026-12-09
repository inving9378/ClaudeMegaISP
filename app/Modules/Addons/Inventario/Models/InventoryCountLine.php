<?php

namespace App\Modules\Addons\Inventario\Models;

use App\Models\InventoryItem;
use Illuminate\Database\Eloquent\Model;

class InventoryCountLine extends Model
{
    protected $guarded = [];

    public function item()
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
