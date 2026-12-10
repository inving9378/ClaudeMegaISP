<?php

namespace App\Modules\Addons\IA\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una plática de cualquier IA que conversa, en el historial central del módulo IA. */
class IAChat extends Model
{
    protected $table = 'ia_chats';

    public const CANALES = [
        'chat_interno' => 'JARVIS',
        'whatsapp' => 'WhatsApp',
        'voz' => 'Llamadas',
        'chat_ia' => 'Chat de Asistente IA',
    ];

    protected $fillable = [
        'origen_tipo', 'origen_id', 'ia_hija_id', 'clave', 'canal', 'contacto_tipo', 'contacto_id', 'contacto_nombre',
        'contacto_telefono', 'user_id', 'titulo', 'resumen', 'estado', 'mensajes_count', 'inicio_at', 'ultimo_at',
        'aprendizaje_at',
    ];

    protected $casts = ['inicio_at' => 'datetime', 'ultimo_at' => 'datetime', 'aprendizaje_at' => 'datetime'];

    public function mensajes(): HasMany
    {
        return $this->hasMany(IAChatMensaje::class, 'ia_chat_id')->orderBy('id');
    }

    public function hija(): BelongsTo
    {
        return $this->belongsTo(IAHija::class, 'ia_hija_id');
    }
}
