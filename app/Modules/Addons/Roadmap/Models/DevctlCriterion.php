<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/** #2201 — criterio verificable de una versión de la metodología. Inmutable. */
class DevctlCriterion extends BaseModel
{
    protected $table = 'devctl_criteria';

    protected $guarded = ['id'];

    protected $casts = [
        'peso'                    => 'float',
        'tipos_componente'        => 'array',
        'bloqueante'              => 'boolean',
        'para_produccion'         => 'boolean',
        'para_comercializacion'   => 'boolean',
        'en_definicion_terminado' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Los criterios no se editan: se crea una versión nueva.');
        });
        static::deleting(function () {
            throw new LogicException('Los criterios no se borran.');
        });
    }

    public function dimension()
    {
        return $this->belongsTo(DevctlDimension::class, 'dimension_id');
    }

    public function aplicaA(string $tipo): bool
    {
        return empty($this->tipos_componente) || in_array($tipo, $this->tipos_componente, true);
    }

    /**
     * Identifica el texto evaluado: una versión nueva que no lo cambie conserva las evaluaciones;
     * si lo cambia, hay que evaluar otra vez.
     */
    public function huella(): string
    {
        return sha1(trim((string) $this->nombre) . "\n" . trim((string) $this->descripcion));
    }
}
