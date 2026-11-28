<?php

namespace App\Modules\Addons\Roadmap\Models;

/** #2207 — hallazgo registrado por una persona. */
class DevctlFinding extends DevctlTracked
{
    protected $table = 'devctl_findings';

    public function clase(): string
    {
        return 'hallazgo';
    }

    public function deudas()
    {
        return $this->hasMany(DevctlDebt::class, 'finding_id');
    }
}
