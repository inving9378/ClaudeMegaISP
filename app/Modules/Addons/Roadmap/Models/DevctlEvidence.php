<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2202 — evidencia de un componente. Append-only: una nueva reemplaza a la anterior al evaluar. */
class DevctlEvidence extends BaseModel
{
    protected $table = 'devctl_evidences';

    public const UPDATED_AT = null;

    public const TIPOS = [
        'prueba_automatica', 'validacion_manual', 'revision_codigo', 'medicion', 'documentacion',
        'auditoria', 'otro',
    ];

    protected $guarded = ['id'];

    protected $casts = ['fecha' => 'date', 'vigente_hasta' => 'date'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('devctl_evidences es append-only: no se edita.');
        });
        static::deleting(function () {
            throw new LogicException('devctl_evidences es append-only: no se borra.');
        });
    }

    /**
     * «historica» = venció o es de otra versión que la que hoy se demuestra. Sin versión declarada
     * en el componente solo cuenta el vencimiento.
     */
    public function vigencia(?string $version): string
    {
        if ($this->vigente_hasta->toDateString() < now()->toDateString()) {
            return 'historica';
        }
        if ($version !== null && $version !== '' && strcasecmp(trim($this->version), trim($version)) !== 0) {
            return 'historica';
        }

        return 'vigente';
    }
}
