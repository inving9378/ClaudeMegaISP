<?php

namespace App\Modules\Addons\MapaRed\Models;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * MR-22 Fase 2c-2 (item roadmap #9990540) — zona de cobertura DECLARADA/editorial: polígono
 * dibujado manualmente por un admin. Distinta de MapaRedSectorInalambrico (MR-26) — esta no
 * se calcula desde la infraestructura, es una afirmación manual del tipo "aquí sí damos
 * servicio". `polygon` sigue el patrón de FleetGeofence::polygon (array de [lat,lng]).
 */
class MapaRedCoverageArea extends BaseModel
{
    use SoftDeletes;

    protected $table = 'mapared_coverage_areas';

    protected $fillable = [
        'nombre',
        'tipo_tecnologia',
        'polygon',
        'activo',
        'color',
        'estado',
        'publicada',
        'origen_region_id',
    ];

    /** #2529: estados de la zona comercial. */
    public const ESTADOS = ['con_servicio', 'en_construccion', 'sin_servicio'];

    protected $casts = [
        'polygon' => 'array',
        'activo'  => 'boolean',
        'publicada' => 'boolean',
    ];

    public static function boot()
    {
        parent::boot();

        static::creating(function (self $area) {
            $area->created_by = auth()->id();
            $area->updated_by = auth()->id();
        });

        static::updating(function (self $area) {
            $area->updated_by = auth()->id();
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    public function scopePublicadas(Builder $query): Builder
    {
        return $query->where('publicada', true);
    }

    /**
     * #2529: `polygon` admite un anillo ([[lat,lng],...]) o, tras unir zonas separadas, varias
     * partes ([[[lat,lng],...], ...]). Devuelve siempre la lista de partes.
     */
    public static function partes(?array $polygon): array
    {
        if (empty($polygon)) {
            return [];
        }

        return is_array($polygon[0][0] ?? null) ? $polygon : [$polygon];
    }

    /** Feature GeoJSON Polygon/MultiPolygon — mismo contrato de salida usado por el resto del módulo. */
    public function toGeoJsonFeature(): array
    {
        $anillos = array_map(function (array $parte) {
            $ring = array_map(fn ($p) => [(float) ($p[1] ?? 0), (float) ($p[0] ?? 0)], $parte);
            if (count($ring) > 0 && $ring[0] !== end($ring)) {
                $ring[] = $ring[0];
            }

            return $ring;
        }, self::partes($this->polygon));

        $geometry = count($anillos) > 1
            ? ['type' => 'MultiPolygon', 'coordinates' => array_map(fn ($r) => [$r], $anillos)]
            : ['type' => 'Polygon', 'coordinates' => [$anillos[0] ?? []]];

        return [
            'type' => 'Feature',
            'geometry' => $geometry,
            'properties' => [
                'id' => $this->id,
                'nombre' => $this->nombre,
                'tipo_tecnologia' => $this->tipo_tecnologia,
                'activo' => $this->activo,
                'color' => $this->color,
                'estado' => $this->estado ?? 'con_servicio',
                'publicada' => (bool) $this->publicada,
            ],
        ];
    }
}
