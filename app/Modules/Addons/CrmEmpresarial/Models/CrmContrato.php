<?php

namespace App\Modules\Addons\CrmEmpresarial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/** Contrato empresarial (item #564). Firmado = inmutable: no se actualiza ni se borra; los cambios son adenda/convenio/contrato nuevo. */
class CrmContrato extends Model
{
    protected $table = 'crm_contratos';
    protected $guarded = ['id'];
    protected $casts = [
        'cargos' => 'array', 'sla' => 'array', 'firmantes' => 'array', 'anexos' => 'array', 'snapshot' => 'array',
        'fecha_inicio_efectiva' => 'date', 'fecha_vencimiento' => 'date', 'firmado_at' => 'datetime',
        'precio_pactado' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $m) => $m->uuid = $m->uuid ?: (string) Str::uuid());
        static::updating(function (self $m) {
            if ($m->getOriginal('estado_firma') === 'firmado') {
                throw new LogicException('Un contrato firmado es inmutable: crea una adenda, convenio o contrato nuevo.');
            }
        });
        static::deleting(function (self $m) {
            if ($m->estado_firma === 'firmado') {
                throw new LogicException('Un contrato firmado no se borra.');
            }
        });
    }

    public function historial() { return $this->hasMany(CrmContratoHistorial::class, 'contrato_id')->orderBy('id'); }
    public function padre() { return $this->belongsTo(self::class, 'contrato_padre_id'); }
}
