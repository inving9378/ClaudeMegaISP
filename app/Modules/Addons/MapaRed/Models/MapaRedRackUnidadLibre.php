<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * #2181 — bloque de unidades libres marcado en un rack (no es un equipo). Ver la migración.
 * Antes de guardar, revisar con Support\UnidadesLibresRack::errores().
 */
class MapaRedRackUnidadLibre extends Model
{
    protected $table = 'mapared_rack_unidades_libres';

    protected $fillable = ['rack_id', 'unidad_inicial', 'cantidad', 'etiqueta'];

    protected $casts = ['rack_id' => 'integer', 'unidad_inicial' => 'integer', 'cantidad' => 'integer'];

    public function rack()
    {
        return $this->belongsTo(MapaRedDevice::class, 'rack_id');
    }
}
