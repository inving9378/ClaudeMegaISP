<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;

/**
 * #2205 — «component_id depende de depende_de_id». No confundir con roadmap_items.depende_de.
 * Descartar es `estado = descartada`; las filas no se borran.
 */
class DevctlDependency extends BaseModel
{
    protected $table = 'devctl_dependencies';

    public const TIPOS = [
        'tecnica', 'funcional', 'datos', 'seguridad', 'operativa', 'regulatoria', 'comercial', 'terceros',
        'infraestructura',
    ];

    public const EXIGENCIAS = ['sin_informacion', 'obligatoria', 'opcional', 'bloqueante', 'recomendada'];

    /** Las que frenan al componente mientras no se resuelvan. */
    public const EXIGENCIAS_QUE_FRENAN = ['obligatoria', 'bloqueante'];

    public const ESTADOS = ['por_confirmar', 'confirmada', 'descartada'];

    /** ¿Lo que se necesita ya está disponible? */
    public const SITUACIONES = ['sin_informacion', 'pendiente', 'resuelta'];

    public const CONFIANZAS = ['sin_informacion', 'baja', 'media', 'alta'];

    protected $guarded = ['id'];

    protected $casts = ['revisado_at' => 'datetime'];

    public function componente()
    {
        return $this->belongsTo(DevctlComponent::class, 'component_id');
    }

    public function dependeDe()
    {
        return $this->belongsTo(DevctlComponent::class, 'depende_de_id');
    }
}
