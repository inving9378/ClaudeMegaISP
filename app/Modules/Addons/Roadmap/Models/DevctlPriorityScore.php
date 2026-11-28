<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2206 — calificación de prioridad de un componente. Append-only: es su propio historial. */
class DevctlPriorityScore extends BaseModel
{
    protected $table = 'devctl_priority_scores';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['factores' => 'array', 'escalamientos' => 'array', 'resultado' => 'array'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('devctl_priority_scores es append-only: no se edita.');
        });
        static::deleting(function () {
            throw new LogicException('devctl_priority_scores es append-only: no se borra.');
        });
    }
}
