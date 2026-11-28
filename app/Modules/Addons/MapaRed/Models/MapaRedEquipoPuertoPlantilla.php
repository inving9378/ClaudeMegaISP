<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Item #1399 — grupo de puertos de un modelo (p. ej. 8 PON en la fila 1, vista frente). */
class MapaRedEquipoPuertoPlantilla extends Model
{
    protected $table = 'mapared_equipo_puerto_plantillas';

    protected $fillable = [
        'modelo_id', 'grupo', 'cantidad', 'fila', 'vista', 'pos_x', 'pos_y',
        'separacion', 'numeracion_inicio', 'conector_defecto',
    ];
}
