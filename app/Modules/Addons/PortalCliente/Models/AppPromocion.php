<?php

namespace App\Modules\Addons\PortalCliente\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promoción de la app de clientes: aviso al abrir (`al_abrir`) y carrusel de abajo. Vigente = activa y hoy dentro de
 * desde/hasta (vacíos = sin límite).
 */
class AppPromocion extends BaseModel
{
    protected $table = 'portal_app_promociones';

    protected $guarded = ['id'];

    protected $casts = [
        'desde'    => 'date:Y-m-d',
        'hasta'    => 'date:Y-m-d',
        'al_abrir' => 'boolean',
        'activa'   => 'boolean',
        'orden'    => 'integer',
    ];

    public function imagen(): BelongsTo
    {
        return $this->belongsTo(AparienciaImagen::class, 'imagen_id');
    }

    public function scopeVigentes(Builder $query): Builder
    {
        $hoy = now()->toDateString();

        return $query->where('activa', true)
            ->where(fn ($q) => $q->whereNull('desde')->orWhere('desde', '<=', $hoy))
            ->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', $hoy))
            ->orderBy('orden')->orderByDesc('id');
    }

    public function vigente(): bool
    {
        $hoy = now()->toDateString();

        return $this->activa
            && (! $this->desde || $this->desde->toDateString() <= $hoy)
            && (! $this->hasta || $this->hasta->toDateString() >= $hoy);
    }
}
