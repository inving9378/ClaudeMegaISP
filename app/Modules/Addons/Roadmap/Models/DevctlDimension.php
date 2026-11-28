<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2201 — dimensión ponderada de una versión de la metodología. Inmutable. */
class DevctlDimension extends BaseModel
{
    protected $table = 'devctl_dimensions';

    protected $guarded = ['id'];

    protected $casts = ['peso' => 'float'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Las dimensiones no se editan: se crea una versión nueva.');
        });
        static::deleting(function () {
            throw new LogicException('Las dimensiones no se borran.');
        });
    }
}
