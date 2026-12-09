<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Drop A1 (#2428): cable de acometida con origen y punto final propio. */
class MapaRedDrop extends Model
{
    protected $table = 'mapared_drops';

    protected $fillable = [
        'enlace_servicio_id', 'salida_id', 'lat_origen', 'lng_origen',
        'lat_fin', 'lng_fin', 'longitud_m', 'estado', 'fibra_descontada_m',
        'client_id', 'caja_layer_id', 'nomenclatura_id', 'revision', 'origen', 'lote',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $d) {
            if ($d->lat_origen !== null && $d->lng_origen !== null && $d->lat_fin !== null && $d->lng_fin !== null) {
                $d->longitud_m = round(self::haversine((float) $d->lat_origen, (float) $d->lng_origen, (float) $d->lat_fin, (float) $d->lng_fin), 2);
            }
        });
    }

    public static function haversine(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $r = 6371000;
        $a = sin(deg2rad($la2 - $la1) / 2) ** 2
            + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($lo2 - $lo1) / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
