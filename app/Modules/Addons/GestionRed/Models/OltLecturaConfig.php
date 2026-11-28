<?php

namespace App\Modules\Addons\GestionRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Fila única con el interruptor global de lectura SSH de OLTs (#1681). Default: APAGADO. */
class OltLecturaConfig extends Model
{
    protected $table = 'olt_lectura_config';

    protected $fillable = ['activa', 'timeout_segundos'];

    protected $casts = ['activa' => 'boolean', 'timeout_segundos' => 'integer'];

    public static function activa(): bool
    {
        try {
            return (bool) optional(static::query()->first())->activa;
        } catch (\Throwable) {
            return false; // sin tabla = apagado
        }
    }
}
