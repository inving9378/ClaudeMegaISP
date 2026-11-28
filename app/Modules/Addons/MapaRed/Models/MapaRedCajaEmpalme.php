<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #2011 — empalme de la caja con tipo, pérdida en dB, quién la midió y cuándo, y si es estimado. */
class MapaRedCajaEmpalme extends Model
{
    protected $table = 'mapared_caja_empalmes';
    public const UNIONES = ['buffer_buffer', 'hilo_hilo', 'hilo_splitter'];
    public const TIPOS = ['fusion', 'mecanico', 'conector'];
    protected $fillable = ['layer_id', 'charola_id', 'union', 'tipo', 'perdida_db', 'estimado', 'medido_por', 'medido_en', 'grupo', 'nota'];
    protected $casts = ['estimado' => 'boolean', 'medido_en' => 'datetime', 'perdida_db' => 'float'];

    public function extremos()
    {
        return $this->hasMany(MapaRedCajaEmpalmeExtremo::class, 'empalme_id')->orderBy('orden');
    }
}
