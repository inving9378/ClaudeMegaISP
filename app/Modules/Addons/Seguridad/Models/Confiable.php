<?php

namespace App\Modules\Addons\Seguridad\Models;

use Illuminate\Database\Eloquent\Model;

/** IP o red que nunca se bloquea (ni a mano ni sola). */
class Confiable extends Model
{
    protected $table = 'seguridad_confiables';

    protected $fillable = ['ip', 'nota', 'creado_por'];
}
