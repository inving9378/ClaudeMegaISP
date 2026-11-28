<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.43 disponible para descarga (25-nov-2026, pedido del jefe de planta externa): al poner un pin,
 * «¿Qué encontraste?» muestra cuatro carpetas con sus actividades, y el pin toma el color de su orden.
 *
 * Viaja en la misma versión que su servidor (catálogo con `grupo`, estado de la orden del pin). El APK se sirve desde
 * dev.meganett.com.mx/downloads, como la 1.42; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 143;
    private const TAMANO = 56742866;

    private const NOVEDADES = [
        '- Mapa: al poner un pin eliges la carpeta (implementación de red, cierres de empalme / NAP, mantenimiento, obra civil) y su actividad',
        '- Mapa: tus pines llevan el color de su orden (pendiente, en proceso o hecha) y al tocarlos dicen cómo va',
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
                'version_name' => '1.43',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV143.apk',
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
