<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;

/** #2201 — funcionalidad de un componente. Su estado lo declara una persona, no el cierre de tareas. */
class DevctlFeature extends BaseModel
{
    protected $table = 'devctl_features';

    public const ESTADOS = ['sin_informacion', 'pendiente', 'en_desarrollo', 'entregada', 'descartada'];

    protected $guarded = ['id'];

    protected $casts = ['comprometida' => 'boolean'];

    public function componente()
    {
        return $this->belongsTo(DevctlComponent::class, 'component_id');
    }
}
