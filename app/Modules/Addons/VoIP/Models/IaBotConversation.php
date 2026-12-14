<?php

namespace App\Modules\Addons\VoIP\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class IaBotConversation extends Model
{
    protected $table = 'ia_bot_conversations';

    protected $fillable = [
        'call_id', 'phone_number', 'customer_id', 'customer_name', 'customer_email',
        'titular_verificado', 'conversation_type', 'started_at', 'ended_at', 'duration', 'transcript',
        'problem_category', 'resolved', 'escalated', 'escalated_to',
        'transferred_at', 'transferred_extension', 'lead_data', 'cost_usd', 'status',
    ];

    protected $casts = [
        'transcript' => 'array',
        'lead_data'  => 'array',
        'resolved'   => 'boolean',
        'escalated'  => 'boolean',
        // null = el número no es de ningún cliente (ver la migración 2026_12_12_100000).
        'titular_verificado' => 'boolean',
        'started_at' => 'datetime',
        'ended_at'   => 'datetime',
        'transferred_at' => 'datetime',
    ];

    /**
     * Lo más que puede durar una llamada con la asistente: el tope de la pantalla (máx. 900 s, o el que
     * tenga guardado si es mayor) más 10 minutos de despedida, pase a la cola y análisis.
     */
    public const MARGEN_CIERRE_SEGUNDOS = 600;

    /**
     * Cierra las llamadas que quedaron «en curso» porque su proceso murió sin poder cerrarlas (un SIGKILL,
     * un reinicio del servidor). 12-dic: las que empezaron hace más que la llamada más larga posible no
     * pueden seguir vivas; quedan fallidas con su hora de cierre. Las que podrían seguir hablando no se
     * tocan. Devuelve cuántas cerró.
     */
    public static function cerrarInterrumpidas(?int $topeSegundos = null): int
    {
        $tope = max(900, (int) ($topeSegundos ?? IaBotConfig::current()->max_duration_seconds));

        return static::query()
            ->where('status', 'in_progress')
            ->where('started_at', '<', now()->subSeconds($tope + self::MARGEN_CIERRE_SEGUNDOS))
            ->update(['status' => 'failed', 'ended_at' => now(), 'updated_at' => now()]);
    }

    public function lead(): HasOne
    {
        return $this->hasOne(IaBotLead::class, 'conversation_id');
    }
}
