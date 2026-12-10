<?php

namespace App\Modules\Addons\IA\Models;

use App\Models\BaseModel;

/**
 * Un módulo del sistema dentro de la Base de conocimiento: su nivel, si está incluido y las notas
 * que la IA recibe junto con sus registros. Qué hijas lo consultan se guarda en cada hija
 * (ia_hijas.modulos). Ver ModulosConocimiento.
 */
class IAModulo extends BaseModel
{
    protected $table = 'ia_modulos';

    protected $fillable = ['slug', 'nombre', 'nivel', 'incluido', 'notas', 'created_by', 'updated_by'];

    protected $casts = [
        'incluido' => 'boolean',
    ];
}
