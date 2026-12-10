<?php

namespace App\Modules\Addons\IA\Models;

use App\Models\BaseModel;

/**
 * La IA padre: lo que todas las hijas comparten (quién es Meganet, reglas para todas, tono).
 * Una sola fila; actual() la crea con lo de fábrica si no existe.
 */
class IAPadre extends BaseModel
{
    protected $table = 'ia_padre';

    protected $fillable = [
        'nombre', 'identidad', 'reglas', 'tono', 'aprendizaje_automatico', 'max_chats_por_hora',
        'max_caracteres_conocimiento', 'updated_by',
    ];

    protected $casts = [
        'aprendizaje_automatico' => 'boolean',
        'max_chats_por_hora' => 'integer',
        'max_caracteres_conocimiento' => 'integer',
    ];

    public static function actual(): self
    {
        return static::query()->first() ?? static::create((array) (config('ia_hijas.padre') ?: ['nombre' => 'IA de Meganet']));
    }
}
