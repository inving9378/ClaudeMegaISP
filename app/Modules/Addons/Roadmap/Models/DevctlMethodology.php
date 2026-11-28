<?php

namespace App\Modules\Addons\Roadmap\Models;

use App\Models\BaseModel;
use LogicException;

/**
 * #2201 — versión de la metodología. Su contenido no se edita: cambiarla es crear otra versión.
 * Los niveles M0–M5 no se muestran mientras `niveles_aprobados_at` esté vacío (decisión de Irving).
 */
class DevctlMethodology extends BaseModel
{
    protected $table = 'devctl_methodologies';

    public const NIVELES = ['M0', 'M1', 'M2', 'M3', 'M4', 'M5'];

    /** Lo único que cambia en una versión ya guardada. */
    private const MUTABLES = [
        'estado', 'activada_at', 'niveles_aprobados_at', 'niveles_aprobados_por_id', 'updated_at',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'niveles'              => 'array',
        'niveles_aprobados_at' => 'datetime',
        'activada_at'          => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $m) {
            if (array_diff(array_keys($m->getDirty()), self::MUTABLES) !== []) {
                throw new LogicException('Una versión de la metodología no se edita: se crea una nueva.');
            }
        });
        static::deleting(function () {
            throw new LogicException('Una versión de la metodología no se borra.');
        });
    }

    public static function activa(): ?self
    {
        return static::where('estado', 'activa')->orderByDesc('version')->first();
    }

    public function dimensiones()
    {
        return $this->hasMany(DevctlDimension::class, 'methodology_id')->orderBy('orden')->orderBy('id');
    }

    public function criterios()
    {
        return $this->hasMany(DevctlCriterion::class, 'methodology_id')->orderBy('orden')->orderBy('id');
    }

    public function nivelesAprobados(): bool
    {
        return $this->niveles_aprobados_at !== null;
    }

    public function aprobarNiveles(int $userId): void
    {
        if ($this->nivelesAprobados()) {
            return;
        }
        $this->update(['niveles_aprobados_at' => now(), 'niveles_aprobados_por_id' => $userId]);
    }
}
