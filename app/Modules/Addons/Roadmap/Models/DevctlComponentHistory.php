<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2199 — historial append-only: se agrega; no se edita ni se borra. */
class DevctlComponentHistory extends BaseModel
{
    protected $table = 'devctl_component_history';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['cambios' => 'array'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('devctl_component_history es append-only: no se edita.');
        });
        static::deleting(function () {
            throw new LogicException('devctl_component_history es append-only: no se borra.');
        });
    }
}
