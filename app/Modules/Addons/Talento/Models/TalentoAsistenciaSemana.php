<?php

namespace App\Modules\Addons\Talento\Models;

use Illuminate\Database\Eloquent\Model;

/** Asistencia y puntualidad de una semana de pago (18-nov-2026). Ver AsistenciaSemanaService. */
class TalentoAsistenciaSemana extends Model
{
    protected $table = 'talento_asistencia_semanas';

    protected $fillable = [
        'colaborador_id', 'rule_id', 'week_start', 'week_end', 'dias_laborales', 'trabajados', 'justificados',
        'faltas', 'sin_justificar', 'retardos', 'bono_asistencia', 'bono_puntualidad', 'descuento_retardos',
        'descuento_estado', 'confirmado_por', 'confirmado_at', 'detalle', 'evaluated_at',
    ];

    protected $casts = [
        'week_start'         => 'date:Y-m-d',
        'week_end'           => 'date:Y-m-d',
        'bono_asistencia'    => 'decimal:2',
        'bono_puntualidad'   => 'decimal:2',
        'descuento_retardos' => 'decimal:2',
        'confirmado_at'      => 'datetime',
        'detalle'            => 'array',
        'evaluated_at'       => 'datetime',
    ];

    public function colaborador()
    {
        return $this->belongsTo(TalentoColaborador::class);
    }

    public function rule()
    {
        return $this->belongsTo(TalentoWeeklyRule::class, 'rule_id');
    }
}
