<?php

namespace App\Modules\Addons\Roadmap\Models;

/** #2207 — deuda técnica, opcionalmente nacida de un hallazgo. */
class DevctlDebt extends DevctlTracked
{
    protected $table = 'devctl_debts';

    public function clase(): string
    {
        return 'deuda';
    }

    public function hallazgo()
    {
        return $this->belongsTo(DevctlFinding::class, 'finding_id');
    }
}
