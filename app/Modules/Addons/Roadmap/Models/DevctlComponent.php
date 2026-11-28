<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;

/**
 * #2199 — componente del inventario de Control de desarrollo.
 *
 * `revisado_at` es el contrato con el descubrimiento: quien guarde una revisión humana DEBE ponerlo
 * (y registrar el cambio en el historial); a partir de ahí `roadmap:control-descubrir` solo mantiene
 * los hechos técnicos (origen, ruta, datos_descubiertos, desaparecido_at).
 */
class DevctlComponent extends BaseModel
{
    protected $table = 'devctl_components';

    public const TIPOS = [
        'modulo', 'submodulo', 'addon', 'core', 'integracion', 'servicio', 'proceso', 'agente_ia',
        'compartido', 'experimental',
    ];

    public const CLASIFICACIONES = ['candidato', 'confirmado', 'excluido', 'obsoleto', 'reemplazado'];

    public const ESTADOS_DESARROLLO = ['sin_informacion', 'pendiente', 'en_desarrollo', 'terminado'];

    public const ESTADOS_OPERATIVOS = ['sin_informacion', 'no_desplegado', 'operando', 'con_fallas', 'retirado'];

    public const ESTADOS_AUDITORIA = ['sin_informacion', 'pendiente', 'en_revision', 'auditado'];

    public const CRITICIDADES = ['sin_informacion', 'baja', 'media', 'alta', 'critica'];

    protected $guarded = ['id'];

    protected $casts = [
        'entornos'           => 'array',
        'datos_descubiertos' => 'array',
        'fecha_inicio'       => 'date',
        'fecha_objetivo'     => 'date',
        'descubierto_at'     => 'datetime',
        'desaparecido_at'    => 'datetime',
        'revisado_at'        => 'datetime',
    ];

    public function etapaPlan()
    {
        return $this->belongsTo(DevctlPlanStage::class, 'plan_stage_id');
    }

    public function padre()
    {
        return $this->belongsTo(self::class, 'padre_id');
    }

    public function hijos()
    {
        return $this->hasMany(self::class, 'padre_id');
    }

    public function historial()
    {
        return $this->hasMany(DevctlComponentHistory::class, 'component_id');
    }

    public function funcionalidades()
    {
        return $this->hasMany(DevctlFeature::class, 'component_id');
    }

    public function evaluaciones()
    {
        return $this->hasMany(DevctlAssessment::class, 'component_id');
    }

    public function evidencias()
    {
        return $this->hasMany(DevctlEvidence::class, 'component_id');
    }

    public function certificaciones()
    {
        return $this->hasMany(DevctlCertification::class, 'component_id');
    }

    /** El estado de cada tarea se lee del item; la tabla de vínculo no lo copia. */
    public function items()
    {
        return $this->belongsToMany(RoadmapItem::class, 'devctl_component_items', 'component_id', 'roadmap_item_id')
            ->withPivot('estado', 'revisado_por_id', 'revisado_at')
            ->withTimestamps();
    }
}
