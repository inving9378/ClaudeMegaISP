<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.56 disponible para descarga (4-dic-2026): evidencia solo con la cámara (sin galería), el logo
 * en la foto del pin y la barra roja cuando la app está conectada al servidor de pruebas.
 *
 * Viaja con su servidor (subirEvidencia rechaza la galería, selloPin con foto_lat/foto_lng). El APK
 * se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 156;
    private const TAMANO = 56895374;

    private const NOVEDADES = [
        '- La evidencia solo se toma con la cámara, en el momento (se quitó «Galería»)',
        '- La foto del pin lleva el logo, y al pie quién la tomó, la fecha, la hora y dónde',
        '- El pin no se guarda sin foto; si sale oscura, tapada o movida, se toma otra',
        '- Barra roja si la app está en el servidor de pruebas; al tocarla cambia a producción',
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
                'version_name' => '1.56',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV156.apk',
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
