<?php

namespace App\Modules\Addons\Inventario\Models;

use Illuminate\Database\Eloquent\Model;

/** #2485 — conteo físico. */
class InventoryCount extends Model
{
    protected $guarded = [];

    protected $casts = ['ciego' => 'boolean', 'closed_at' => 'datetime', 'approved_at' => 'datetime', 'reverted_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(InventoryCountLine::class);
    }

    public function modelable()
    {
        return $this->morphTo();
    }
}
