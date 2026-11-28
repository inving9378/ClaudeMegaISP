<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;

/** #2206 — etapa del plan maestro de consolidación (área). */
class DevctlPlanStage extends BaseModel
{
    protected $table = 'devctl_plan_stages';

    protected $guarded = ['id'];

    protected $casts = ['congelada' => 'boolean', 'historial' => 'array'];
}
