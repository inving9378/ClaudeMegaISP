<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

/**
 * Catálogo editable de categorías de hallazgo (item #1311). Nunca se borran: activo=0.
 * `grupo`: la carpeta en la que la app agrupa las actividades al poner un pin (25-nov-2026).
 */
class TalentoHallazgoCategoria extends BaseModel
{
    protected $table = 'talento_hallazgo_categorias';

    protected $fillable = ['nombre', 'grupo', 'descripcion', 'severidad_sugerida', 'activo', 'orden', 'created_by', 'updated_by'];

    protected $casts = [
        'activo' => 'boolean',
        'orden'  => 'integer',
    ];
}
