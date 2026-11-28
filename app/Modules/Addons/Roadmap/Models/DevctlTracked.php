<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2207 — base de hallazgos y deuda técnica. No se borran: se resuelven o se descartan. */
abstract class DevctlTracked extends BaseModel
{
    public const ESTADOS = ['abierto', 'resuelto', 'descartado'];

    public const SEVERIDADES = ['sin_informacion', 'baja', 'media', 'alta', 'critica'];

    protected $guarded = ['id'];

    protected $casts = ['bloqueo' => 'boolean', 'propuesta_at' => 'datetime', 'aprobada_at' => 'datetime', 'cerrado_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('Los hallazgos y la deuda no se borran.');
        });
    }

    /** 'hallazgo' | 'deuda' */
    abstract public function clase(): string;

    public function componente()
    {
        return $this->belongsTo(DevctlComponent::class, 'component_id');
    }
}
