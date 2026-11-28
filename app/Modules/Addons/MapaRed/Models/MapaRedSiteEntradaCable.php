<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1976 — cable que entra por una entrada del site (tabla puente). Ver la migración. */
class MapaRedSiteEntradaCable extends Model
{
    protected $table = 'mapared_site_entrada_cables';

    protected $fillable = ['layer_id', 'entrada_id', 'cable_id', 'orden'];

    protected $casts = ['orden' => 'integer'];
}
