<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #2011 — splitter dentro de una charola de la caja (ratio y pérdida de inserción configurable). */
class MapaRedCajaSplitter extends Model
{
    protected $table = 'mapared_caja_splitters';
    public const RATIOS = ['1:2', '1:4', '1:8', '1:16', '1:32'];
    protected $fillable = ['layer_id', 'splitter_id', 'charola_id', 'ratio', 'perdida_insercion_db', 'estimado'];
    protected $casts = ['estimado' => 'boolean'];

    public function puertos(): int
    {
        return (int) substr($this->ratio, 2);
    }

    /** Pérdida efectiva: la guardada o la sugerida de config. */
    public function perdidaEfectiva(): float
    {
        return $this->perdida_insercion_db !== null
            ? (float) $this->perdida_insercion_db
            : (float) config('mapared.caja_servicio.perdida_splitter_db.'.$this->ratio, 0);
    }
}
