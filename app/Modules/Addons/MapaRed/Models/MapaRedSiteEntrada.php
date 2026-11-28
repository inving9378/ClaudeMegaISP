<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1398 — entrada de fibra de un site (lado y posición sobre ese lado). Ver la migración. */
class MapaRedSiteEntrada extends Model
{
    protected $table = 'mapared_site_entradas';

    public const LADOS = ['izquierda', 'derecha']; // #1983: arriba/abajo retirados
    public const TIPOS = ['troncal', 'ducto'];

    protected $fillable = ['layer_id', 'nombre', 'lado', 'lado_anterior', 'posicion', 'tipo', 'cable_id', 'notas'];

    protected $casts = ['posicion' => 'integer', 'cable_id' => 'integer'];
}
