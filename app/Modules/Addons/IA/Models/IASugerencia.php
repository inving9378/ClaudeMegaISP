<?php

namespace App\Modules\Addons\IA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Algo que se aprendió de un chat o de un entrenamiento. Las automáticas (del personal) ya
 * quedaron aplicadas como ficha; las de clientes y las preguntas sin respuesta esperan a una persona.
 */
class IASugerencia extends Model
{
    protected $table = 'ia_sugerencias';

    public const TIPOS = [
        'respuesta_persona' => 'Respuesta de una persona del equipo',
        'correccion' => 'Corrección del personal',
        'pregunta_sin_respuesta' => 'Pregunta que no supo contestar',
        'dato_cliente' => 'Lo dijo un cliente',
        'entrenamiento' => 'Entrenamiento',
    ];

    protected $fillable = [
        'tipo', 'tema', 'titulo', 'contenido', 'nivel', 'estado', 'automatica', 'ia_chat_id', 'ia_hija_id',
        'conocimiento_id', 'motivo', 'revisado_por', 'revisado_at',
    ];

    protected $casts = ['automatica' => 'boolean', 'revisado_at' => 'datetime'];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(IAChat::class, 'ia_chat_id');
    }

    public function hija(): BelongsTo
    {
        return $this->belongsTo(IAHija::class, 'ia_hija_id');
    }
}
