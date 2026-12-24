<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;

/** Drop A1 (#2428): cable de acometida con origen y punto final propio. */
class MapaRedDrop extends Model
{
    protected $table = 'mapared_drops';

    public const ACTIVO = 'activo';       // en uso
    public const DEJADO = 'dejado';       // instalado sin cliente
    public const RETIRADO = 'retirado';

    /** #3106 — cambios que quedan en `folio_historial`. */
    private const HISTORIADOS = ['folio_etiqueta', 'client_id', 'enlace_servicio_id', 'estado', 'reconectado_at'];

    protected $fillable = [
        'enlace_servicio_id', 'salida_id', 'lat_origen', 'lng_origen',
        'lat_fin', 'lng_fin', 'longitud_m', 'estado', 'fibra_descontada_m',
        'client_id', 'caja_layer_id', 'nomenclatura_id', 'revision', 'origen', 'lote',
        'folio_etiqueta', 'folio_historial', 'reconectado_at',
    ];

    protected $casts = ['folio_historial' => 'array', 'reconectado_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (self $d) {
            if ($d->lat_origen !== null && $d->lng_origen !== null && $d->lat_fin !== null && $d->lng_fin !== null) {
                $d->longitud_m = round(self::haversine((float) $d->lat_origen, (float) $d->lng_origen, (float) $d->lat_fin, (float) $d->lng_fin), 2);
            }
            // #3106 — historial de a qué cliente/servicio estuvo ligado (solo identificadores).
            if ($d->isDirty(self::HISTORIADOS)) {
                $d->folio_historial = [...($d->folio_historial ?? []), [
                    'fecha' => now()->toDateTimeString(), 'folio' => $d->folio_etiqueta, 'estado' => $d->estado ?? self::ACTIVO,
                    'client_id' => $d->client_id, 'enlace_servicio_id' => $d->enlace_servicio_id, 'user_id' => auth()->id(),
                ]];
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
