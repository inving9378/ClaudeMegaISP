<?php

namespace App\Modules\Addons\IA\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto de una ficha en cada cambio: para ver quién cambió qué y regresar a una versión anterior. */
class IAConocimientoVersion extends Model
{
    protected $table = 'ia_conocimiento_versiones';

    public const UPDATED_AT = null;

    protected $fillable = ['conocimiento_id', 'version', 'accion', 'tema', 'titulo', 'contenido', 'nivel', 'activo', 'user_id', 'por'];

    protected $casts = ['activo' => 'boolean', 'version' => 'integer'];
}
