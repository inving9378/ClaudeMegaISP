<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Persona con acceso a un almacén (#2374). level: visor | operador | responsable. */
class InventoryStoreMember extends Model
{
    public const NIVELES = ['visor', 'operador', 'responsable'];

    protected $fillable = ['inventory_store_id', 'user_id', 'level'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
