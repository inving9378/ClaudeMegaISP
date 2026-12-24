<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** #3069 — color de la línea fija de la ruta encendida por tamaño de cable (número de hilos). */
class MapaRedColorTamano extends Model
{
    protected $table = 'mapared_colores_tamano';

    protected $fillable = ['numero_hilos', 'etiqueta', 'color', 'orden'];

    protected $casts = ['numero_hilos' => 'integer', 'orden' => 'integer'];
}
