<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

class TalentoWeeklyRule extends BaseModel
{
    protected $table = 'talento_weekly_rules';

    protected $fillable = [
        'name', 'roles', 'metric_type', 'base_salary', 'max_loss_db',
        'hora_entrada', 'tolerancia_min', 'bono_asistencia', 'bono_puntualidad', 'descuento_retardo',
        'bono_calidad', 'calidad_max_db', 'calidad_dbm_bajo', 'descuento_calidad_bajo', 'calidad_dbm_fuera', 'descuento_calidad_fuera',
        'bono_calificacion', 'calificacion_minima', 'bono_atencion', 'atencion_minima', 'min_prospects', 'min_sales',
        'penalty_type_id', 'bonus_prospects_threshold', 'bonus_sales_threshold',
        'bonus_amount', 'active',
    ];

    protected $casts = [
        'roles'        => 'array',
        'base_salary'  => 'decimal:2',
        'bono_asistencia'   => 'decimal:2',
        'bono_puntualidad'  => 'decimal:2',
        'descuento_retardo' => 'decimal:2',
        'tolerancia_min'    => 'integer',
        'bono_calidad'      => 'decimal:2',
        'calidad_max_db'    => 'decimal:2',
        'calidad_dbm_bajo'        => 'decimal:2',
        'descuento_calidad_bajo'  => 'decimal:2',
        'calidad_dbm_fuera'       => 'decimal:2',
        'descuento_calidad_fuera' => 'decimal:2',
        'bono_calificacion'   => 'decimal:2',
        'calificacion_minima' => 'decimal:2',
        'bono_atencion'       => 'decimal:2',
        'atencion_minima'     => 'decimal:2',
        'max_loss_db'  => 'decimal:2',
        'bonus_amount' => 'decimal:2',
        'active'       => 'boolean',
    ];

    public function penaltyType()
    {
        return $this->belongsTo(TalentoPenaltyType::class, 'penalty_type_id');
    }

    public function scopeActive($q)
    {
        return $q->where('active', true);
    }

    /**
     * Normaliza un arreglo de nombres de rol a la forma canónica usada
     * para comparar combinaciones (orden alfabético, sin duplicados).
     */
    public static function normalizeRoles(array $roles): array
    {
        $roles = array_values(array_unique($roles));
        sort($roles);
        return $roles;
    }
}
