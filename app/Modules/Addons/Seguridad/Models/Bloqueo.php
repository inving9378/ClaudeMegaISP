<?php

namespace App\Modules\Addons\Seguridad\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un bloqueo de una IP o red. Nunca se borra: al quitarlo se llena `quitado_en`, así queda el
 * historial de quién bloqueó y quién desbloqueó.
 */
class Bloqueo extends Model
{
    public const TEMPORAL = 'temporal';

    public const PERMANENTE = 'permanente';

    public const MANUAL = 'manual';

    public const AUTOMATICO = 'automatico';

    public const REINCIDENTE = 'reincidente';

    public const FAIL2BAN = 'fail2ban';

    protected $table = 'seguridad_bloqueos';

    protected $fillable = ['ip', 'tipo', 'origen', 'servicio', 'jaula', 'motivo', 'desde', 'hasta', 'creado_por',
        'quitado_en', 'quitado_por', 'quitado_motivo'];

    protected $casts = [
        'desde'      => 'datetime',
        'hasta'      => 'datetime',
        'quitado_en' => 'datetime',
    ];

    /** Vigentes: sin quitar y, si son temporales, sin vencer. */
    public function scopeActivos(Builder $q): Builder
    {
        return $q->whereNull('quitado_en')
            ->where(fn ($w) => $w->where('tipo', self::PERMANENTE)->orWhere('hasta', '>', now()));
    }

    public function activo(): bool
    {
        return $this->quitado_en === null && ($this->tipo === self::PERMANENTE || ($this->hasta && $this->hasta->isFuture()));
    }
}
