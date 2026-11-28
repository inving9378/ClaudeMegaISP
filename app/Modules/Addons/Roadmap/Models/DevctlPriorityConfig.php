<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2206 — versión de la configuración de prioridades. No se edita: cambiarla es una versión nueva. */
class DevctlPriorityConfig extends BaseModel
{
    protected $table = 'devctl_priority_config';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['pesos' => 'array', 'umbrales' => 'array', 'escalamientos' => 'array'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('devctl_priority_config no se edita: se crea una versión nueva.');
        });
        static::deleting(function () {
            throw new LogicException('devctl_priority_config no se borra.');
        });
    }

    /** La vigente es la última versión. */
    public static function vigente(): ?self
    {
        return static::query()->orderByDesc('version')->first();
    }
}
