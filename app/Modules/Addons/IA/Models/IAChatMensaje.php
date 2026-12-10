<?php

namespace App\Modules\Addons\IA\Models;

use Illuminate\Database\Eloquent\Model;

class IAChatMensaje extends Model
{
    protected $table = 'ia_chat_mensajes';

    public const UPDATED_AT = null;

    protected $fillable = ['ia_chat_id', 'rol', 'contenido', 'meta', 'origen_mensaje_id', 'created_at'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];
}
