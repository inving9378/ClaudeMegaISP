<?php

namespace App\Modules\Addons\Roadmap\Control;

use App\Models\BaseModel;

/** #3463 — una corrida de auditoría de Control de desarrollo (Fase 5.a de #2198). */
class DevctlAuditRun extends BaseModel
{
    protected $table = 'devctl_audit_runs';

    public const ESTADOS = ['pendiente', 'en_curso', 'completada', 'fallida', 'cancelada'];

    protected $guarded = ['id'];

    protected $casts = [
        'inicio_at' => 'datetime',
        'fin_at' => 'datetime',
        'duracion_seg' => 'integer',
        'intentos' => 'integer',
        'hallazgos_confirmados' => 'integer',
        'hallazgos_sospechas' => 'integer',
    ];
}
