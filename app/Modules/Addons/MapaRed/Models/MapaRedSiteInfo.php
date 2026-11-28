<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #1397 — ficha de Información de un site (estado, tipo, dirección, medidas). Ver la migración. */
class MapaRedSiteInfo extends Model
{
    protected $table = 'mapared_site_info';

    public const ESTADOS = ['activo', 'en_construccion', 'inactivo'];

    protected $fillable = ['layer_id', 'estado', 'tipo_id', 'direccion', 'largo_m', 'ancho_m', 'holgura_m'];

    protected $casts = [
        'tipo_id' => 'integer',
        'largo_m' => 'float',
        'ancho_m' => 'float',
        'holgura_m' => 'float',
    ];
}
