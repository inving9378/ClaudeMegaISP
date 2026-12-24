<?php

namespace App\Modules\Addons\MapaRed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * #3229 — modelo de caja (NAP, panel…) que identifica y dibuja una caja. Un modelo nunca se borra,
 * solo se desactiva: las cajas que lo usan lo siguen mostrando.
 */
class MapaRedModeloCaja extends Model
{
    protected $table = 'mapared_modelos_caja';

    protected $fillable = ['nombre', 'marca', 'icono', 'activo', 'orden', 'entradas'];

    protected $casts = ['activo' => 'boolean', 'orden' => 'integer', 'entradas' => 'integer'];

    /** Conjunto fijo de iconos de caja (Material Design Icons servidos por el sistema). */
    public const ICONOS = [
        'mdi-lan', 'mdi-sitemap', 'mdi-server', 'mdi-server-network', 'mdi-wall', 'mdi-dome-light',
        'mdi-file-cabinet', 'mdi-package-variant-closed', 'mdi-router-network', 'mdi-switch', 'mdi-help-box',
    ];

    /** Modelos genéricos de ejemplo; los ids son los que acordó #3228. */
    public const GENERICOS = [
        1 => ['NAP de 8 puertos', 'mdi-lan'],
        2 => ['NAP de 16 puertos', 'mdi-sitemap'],
        3 => ['Panel de 48 puertos', 'mdi-server'],
        4 => ['Panel de 96 puertos', 'mdi-server-network'],
        5 => ['Caja de pared', 'mdi-wall'],
        6 => ['Caja tipo domo', 'mdi-dome-light'],
        7 => ['Gabinete exterior', 'mdi-file-cabinet'],
        8 => ['Otro modelo', 'mdi-help-box'],
    ];

    /** Idempotente: solo inserta los que faltan, sin pisar lo que la empresa haya editado. */
    public static function sembrar(): void
    {
        $ahora = now();
        $filas = [];
        foreach (self::GENERICOS as $id => [$nombre, $icono]) {
            $filas[] = ['id' => $id, 'nombre' => $nombre, 'icono' => $icono, 'activo' => true, 'orden' => $id,
                'created_at' => $ahora, 'updated_at' => $ahora];
        }
        DB::table('mapared_modelos_caja')->insertOrIgnore($filas);
    }
}
