<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1397 — tipo de site (lista administrable). */
class MapaRedTipoSite extends Model
{
    protected $table = 'mapared_tipos_site';

    protected $fillable = ['nombre', 'activo'];

    protected $casts = ['activo' => 'boolean'];
}
