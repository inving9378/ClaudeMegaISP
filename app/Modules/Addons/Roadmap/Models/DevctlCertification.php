<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use App\Modules\Addons\Roadmap\Services\Control\CertificacionComponentes;
use LogicException;

/**
 * #2202 — certificación de una versión. Solo la crea CertificacionComponentes (persona con sesión
 * web). Después lo único que cambia es su paso a «pendiente de revalidación»; no se borra.
 */
class DevctlCertification extends BaseModel
{
    protected $table = 'devctl_certifications';

    private const MUTABLES = [
        'estado', 'revalidacion_motivo', 'revalidacion_detalle', 'revalidacion_por_id', 'revalidacion_at',
        'updated_at',
    ];

    protected $guarded = ['id'];

    protected $casts = ['resumen' => 'array', 'certificada_at' => 'datetime', 'revalidacion_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function () {
            if (! CertificacionComponentes::certificando()) {
                throw new LogicException('Una certificación solo la registra una persona desde la pantalla.');
            }
        });
        static::updating(function (self $c) {
            if (array_diff(array_keys($c->getDirty()), self::MUTABLES) !== []
                || ($c->isDirty('estado') && $c->estado !== 'pendiente_revalidacion')) {
                throw new LogicException('Una certificación no se edita: solo pasa a pendiente de revalidación.');
            }
        });
        static::deleting(function () {
            throw new LogicException('Las certificaciones no se borran.');
        });
    }
}
