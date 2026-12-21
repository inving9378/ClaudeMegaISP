<?php

namespace App\Modules\Addons\PortalCliente\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promoción de la app de clientes: aviso al abrir (`al_abrir`) y banner. Vigente = activa y hoy dentro de
 * desde/hasta (vacíos = sin límite).
 *
 * Audiencia (19-dic-2026): `segmentos`, `estados_pago` y `servicios` (ver AudienciaCliente). Cada lista vacía = para
 * todos; con las tres vacías la promoción es general y es la única que se muestra sin sesión (la app vieja, el
 * conmutador de Blaster). Con varias llenas, el cliente tiene que cumplir todas.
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
        'segmentos'    => 'array',
        'estados_pago' => 'array',
        'servicios'    => 'array',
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

    public function esGeneral(): bool
    {
        return empty($this->segmentos) && empty($this->estados_pago) && empty($this->servicios);
    }

    /** @param array{segmento: string, estado_pago: string, servicios: array<int, string>} $perfil de AudienciaCliente */
    public function aplicaA(array $perfil): bool
    {
        return (empty($this->segmentos) || in_array($perfil['segmento'], $this->segmentos, true))
            && (empty($this->estados_pago) || in_array($perfil['estado_pago'], $this->estados_pago, true))
            && (empty($this->servicios) || array_intersect($this->servicios, $perfil['servicios']) !== []);
    }

    /** Lo que recibe la app (sin sesión solo las generales; con sesión las que le tocan al cliente). */
    public function paraApp(): array
    {
        return [
            'id'         => $this->id,
            'titulo'     => $this->titulo,
            'texto'      => $this->texto,
            'enlace'     => $this->enlace,
            'al_abrir'   => (bool) $this->al_abrir,
            'general'    => $this->esGeneral(),
            'imagen_url' => $this->imagen ? route('portal.app.promociones.imagen', ['uuid' => $this->imagen->uuid]) : null,
        ];
    }

    public function vigente(): bool
    {
        $hoy = now()->toDateString();

        return $this->activa
            && (! $this->desde || $this->desde->toDateString() <= $hoy)
            && (! $this->hasta || $this->hasta->toDateString() >= $hoy);
    }
}
