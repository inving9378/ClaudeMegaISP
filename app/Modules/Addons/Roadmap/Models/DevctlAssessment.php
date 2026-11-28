<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2201 — evaluación de un criterio en un componente. Append-only: se corrige agregando otra. */
class DevctlAssessment extends BaseModel
{
    protected $table = 'devctl_assessments';

    public const UPDATED_AT = null;

    public const RESULTADOS = ['cumple', 'parcial', 'no_cumple', 'no_evaluado', 'no_aplica'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('devctl_assessments es append-only: no se edita.');
        });
        static::deleting(function () {
            throw new LogicException('devctl_assessments es append-only: no se borra.');
        });
    }

    public function evidencias()
    {
        return $this->belongsToMany(DevctlEvidence::class, 'devctl_assessment_evidences', 'assessment_id', 'evidence_id');
    }
}
