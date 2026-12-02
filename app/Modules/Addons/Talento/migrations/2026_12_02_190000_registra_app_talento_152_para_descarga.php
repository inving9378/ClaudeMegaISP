<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.52 disponible para descarga (2-dic-2026, pedido del jefe de planta externa): órdenes y carpetas del
 * área, tiempo estimado contra real con el motivo, la ruta como orden, trayectos, medir distancias en el mapa y el
 * arreglo de «Iniciar ruta» que se cerraba en la 1.49.
 *
 * Viaja con su servidor (main de dev 0ae768f0a: PlantaExterna, TiemposOrdenService, TrayectosService). El APK se sirve
 * desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las anteriores. Si
 * ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 152;
    private const TAMANO = 56864902;

    private const NOVEDADES = [
        '- Planta externa: ves las carpetas y órdenes de tu encargado; si trabajas una que no es tuya, pasa a tu nombre',
        '- Tiempo estimado de cada orden contra lo que llevas; si te pasas, al cerrar escribes por qué',
        '- «Comenzar trayecto» al cerrar una orden; termina solo al iniciar la siguiente',
        '- Crear la orden de una ruta desde la carpeta, y medir distancias en el mapa',
        '- Arreglado: «Iniciar ruta» ya no se cierra',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('talento_app_releases')
            || DB::table('talento_app_releases')->where('version_code', '>=', self::CODIGO)->exists()) {
            return;
        }

        DB::transaction(function () {
            $anterior = (string) DB::table('talento_app_releases')->orderByDesc('version_code')->value('changelog');
            DB::table('talento_app_releases')->where('active', true)->update(['active' => false, 'updated_at' => now()]);
            DB::table('talento_app_releases')->insert([
                'version_name' => '1.52',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV152.apk',
                'file_size' => self::TAMANO,
                'changelog' => implode("\n", array_filter([...self::NOVEDADES, $anterior])),
                'is_mandatory' => false,
                'active' => true,
                'released_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /** Vuelve a dejar activa la versión anterior. */
    public function down(): void
    {
        DB::transaction(function () {
            DB::table('talento_app_releases')->where('version_code', self::CODIGO)->delete();
            $anterior = DB::table('talento_app_releases')->orderByDesc('version_code')->value('id');
            $anterior && DB::table('talento_app_releases')->where('id', $anterior)->update(['active' => true, 'updated_at' => now()]);
        });
    }
};
