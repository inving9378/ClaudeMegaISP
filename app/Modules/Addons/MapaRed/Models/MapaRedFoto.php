<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * MR-23 fase 4c (item roadmap #9990455) — foto adjunta a un nodo o enlace del Mapa de Red,
 * vía relación polimórfica `fotoable` (MapaRedLayer/MapaRedDevice/MapaRedProyect/
 * MapaRedEnlaceServicio/MapaRedFiber). Desde #1732 las subidas nuevas van al disco privado `fotos_privadas`; el campo `disk` dice dónde vive cada una.
 * Las URLs siempre pasan por la ruta con permiso (nunca /storage).
 */
class MapaRedFoto extends Model
{
    protected $table = 'mapared_fotos';

    protected $fillable = [
        'bytes', 'bytes_original', 'exif_json',
        'fotoable_type',
        'fotoable_id',
        'path',
        'thumb_path',
        'disk',
        'caption',
        'orden',
        'uploaded_by',
    ];

    protected $appends = ['url', 'thumb_url'];

    public function fotoable(): MorphTo
    {
        return $this->morphTo();
    }

    public function getUrlAttribute(): string
    {
        return route('mapa-red.api.fotos.archivo', ['id' => $this->id], false);
    }

    public function getThumbUrlAttribute(): ?string
    {
        return $this->thumb_path ? route('mapa-red.api.fotos.archivo', ['id' => $this->id, 'thumb' => 1], false) : null;
    }
}
