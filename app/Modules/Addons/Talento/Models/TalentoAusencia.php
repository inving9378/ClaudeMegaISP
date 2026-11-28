<?php

namespace App\Modules\Addons\Talento\Models;

use App\Models\BaseModel;

/**
 * Ausencia justificada por rango de fechas (18-nov-2026): vacaciones, permiso o incapacidad de una persona,
 * o un día no laborable de la empresa (colaborador_id null). Sin goce descuenta del sueldo base.
 */
class TalentoAusencia extends BaseModel
{
    protected $table = 'talento_ausencias';

    public const TIPOS = ['vacaciones' => 'Vacaciones', 'permiso' => 'Permiso', 'incapacidad' => 'Incapacidad', 'no_laborable' => 'No laborable (empresa)'];

    protected $fillable = ['colaborador_id', 'tipo', 'desde', 'hasta', 'con_goce', 'notas'];

    protected $casts = [
        'desde'    => 'date:Y-m-d',
        'hasta'    => 'date:Y-m-d',
        'con_goce' => 'boolean',
    ];

    public function colaborador()
    {
        return $this->belongsTo(TalentoColaborador::class);
    }

    /** Las de la persona y las de toda la empresa que tocan el rango [desde, hasta]. */
    public function scopeQueAplicanA($query, int $colaboradorId, string $desde, string $hasta)
    {
        return $query->where(fn ($q) => $q->where('colaborador_id', $colaboradorId)->orWhereNull('colaborador_id'))
            ->where('desde', '<=', $hasta)
            ->where('hasta', '>=', $desde);
    }
}
