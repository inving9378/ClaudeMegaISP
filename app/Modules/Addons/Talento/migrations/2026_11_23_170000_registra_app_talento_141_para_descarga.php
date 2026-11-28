<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.41 disponible para descarga (23-nov-2026, David): los ajustes del mapa que pidió el encargado de
 * planta externa (capas y colores en un desplegable, cajas desde el zoom 16, a quién asignar desde el pin y la orden
 * de su propio pin). Sube de versión para que a los teléfonos les llegue el aviso de actualización.
 *
 * Viaja en la misma versión que su servidor (MapaCampoService::carpetasRed, personas de_area). El APK se sirve desde
 * dev.meganett.com.mx/downloads, como la 1.40; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 141;
    private const TAMANO = 56737822;

    private const NOVEDADES = [
        '- Mapa: se ve solo la red vigente, sin las líneas repetidas; las cajas aparecen al acercarte',
        '- Mapa: «Capas y colores» se abre y se cierra para no tapar el mapa',
        '- Encargado: al crear la orden desde un pin eliges a quién asignarla desde el principio, primero la gente de planta externa y luego las demás personas',
        '- Encargado: creas la orden desde un pin que pusiste tú, sin enviarte la carpeta',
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
                'version_name' => '1.41',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV141.apk',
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
