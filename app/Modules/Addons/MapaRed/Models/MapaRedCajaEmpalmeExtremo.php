<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #2011 — extremo de un empalme: un extremo de hilo (caja_hilo_id) o un puerto de splitter. */
class MapaRedCajaEmpalmeExtremo extends Model
{
    protected $table = 'mapared_caja_empalme_extremos';
    protected $fillable = ['empalme_id', 'orden', 'caja_hilo_id', 'splitter_id', 'splitter_puerto'];
}
