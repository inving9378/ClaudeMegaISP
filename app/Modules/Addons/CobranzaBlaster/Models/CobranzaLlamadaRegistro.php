<?php

namespace App\Modules\Addons\CobranzaBlaster\Models;

use Illuminate\Database\Eloquent\Model;

/** El registro guardado de una llamada de prueba del Sandbox (21-dic): ver Services\RegistroLlamada. */
class CobranzaLlamadaRegistro extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'cobranza_llamada_registros';

    protected $fillable = ['llamada_id', 'motivo', 'datos'];

    protected $casts = ['datos' => 'array'];
}
