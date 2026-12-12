<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** #2785 — raqueta (reserva de cable) en un punto del cable. Ver la migración. */
class MapaRedRaqueta extends Model
{
    protected $table = 'mapared_raquetas';

    protected $fillable = ['cable_id', 'posicion_m', 'largo_m', 'nota', 'editado_por'];

    protected $casts = ['posicion_m' => 'float', 'largo_m' => 'float'];

    protected static function booted(): void
    {
        static::saving(function (self $r) {
            if ((float) $r->largo_m <= 0) {
                throw new \InvalidArgumentException('El largo de la raqueta debe ser mayor que 0.');
            }
        });
    }

    public function cable(): BelongsTo
    {
        return $this->belongsTo(MapaRedCable::class, 'cable_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(MapaRedRaquetaHistorial::class, 'raqueta_id');
    }
}
