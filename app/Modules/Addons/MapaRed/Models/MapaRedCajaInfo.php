<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #2410 — ficha de una caja de empalme (junction_box). Ver la migración. */
class MapaRedCajaInfo extends Model
{
    protected $table = 'mapared_caja_info';

    public const ESTADOS = ['activa', 'en_construccion', 'inactiva'];
    public const MONTAJES = ['poste', 'pared', 'subterraneo', 'aereo', 'otro'];
    public const CAMPOS = ['estado', 'direccion_referencia', 'montaje', 'poste', 'altura_m', 'modelo_id',
        'fecha_instalacion', 'responsable', 'notas'];

    protected $fillable = ['layer_id', 'estado', 'direccion_referencia', 'montaje', 'poste', 'altura_m',
        'modelo_id', 'fecha_instalacion', 'responsable', 'notas'];

    protected $casts = ['altura_m' => 'float', 'modelo_id' => 'integer', 'fecha_instalacion' => 'date:Y-m-d'];
}
