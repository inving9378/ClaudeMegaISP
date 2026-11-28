<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2207 — congelamiento, límite o excepción. Solo avisa. No se borra: se levanta. */
class DevctlFreeze extends BaseModel
{
    protected $table = 'devctl_freezes';

    public const CLASES = ['congelamiento', 'limite'];

    protected $guarded = ['id'];

    protected $casts = ['hasta' => 'date', 'levantada_at' => 'datetime', 'limite_en_curso' => 'integer'];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('devctl_freezes no se borra: se levanta.');
        });
    }

    /** Sin levantar y sin vencer. */
    public function scopeActivos($query)
    {
        return $query->whereNull('levantada_at')
            ->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', now()->toDateString()));
    }

    public function componente()
    {
        return $this->belongsTo(DevctlComponent::class, 'component_id');
    }
}
