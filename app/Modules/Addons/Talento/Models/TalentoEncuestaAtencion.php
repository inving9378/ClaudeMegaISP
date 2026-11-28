<?php

namespace App\Modules\Addons\Talento\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Encuesta de atención de un ticket que levantó alguien de Mostrador (23-nov-2026). Canal «correo» (el cliente
 * contesta en la liga) o «llamada» (quien llama captura las respuestas). Ver EncuestaAtencionService.
 */
class TalentoEncuestaAtencion extends Model
{
    public const PENDIENTE = 'pendiente';
    public const RESPONDIDA = 'respondida';
    public const SIN_RESPUESTA = 'sin_respuesta';

    public const RESUELTO = ['si' => 'Sí', 'no' => 'No', 'en_proceso' => 'Todavía no'];

    protected $table = 'talento_encuestas_atencion';

    protected $fillable = [
        'ticket_id', 'colaborador_id', 'client_id', 'canal', 'correo', 'telefono', 'token', 'estado', 'enviada_at',
        'intentos_llamada', 'ultimo_intento_at', 'calificacion', 'resuelto', 'comentario', 'respondida_at', 'capturada_por',
    ];

    protected $casts = [
        'enviada_at'        => 'datetime',
        'ultimo_intento_at' => 'datetime',
        'respondida_at'     => 'datetime',
        'calificacion'      => 'integer',
        'intentos_llamada'  => 'integer',
    ];

    public function colaborador()
    {
        return $this->belongsTo(TalentoColaborador::class, 'colaborador_id');
    }
}
