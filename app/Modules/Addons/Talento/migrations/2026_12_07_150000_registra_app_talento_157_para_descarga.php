<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.57 disponible para descarga (7-dic-2026): pedidos del jefe de planta externa. Galería solo para
 * el jefe de un área o con permiso, cierre a nombre de su gente, eliminar orden desde la app y horas en órdenes y
 * en traslados (las suyas junto a «Iniciar mi día» y las de su gente por día o semana, con eficiencia y calidad).
 *
 * Viaja con su servidor (PermisosApp::galeria, DELETE /ots/{id}, /tiempos/mio y /tiempos/equipo). El APK se sirve
 * desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 157;
    private const TAMANO = 56915926;

    private const NOVEDADES = [
        '- El jefe del área puede subir evidencias desde la galería (por ejemplo, fotos que le mandaron); quedan marcadas «De galería»',
        '- El jefe puede subir fotos y cerrar las órdenes de su gente: la orden y sus puntos siguen siendo de quien la tiene',
        '- «Eliminar orden» en el detalle de la orden, con el motivo (creada por error, duplicada, cliente canceló u otro)',
        '- Junto a «Iniciar mi día»: horas en órdenes y en traslados de hoy y de la semana; al terminar el día, el resumen',
        '- «Tiempos de mi gente» en Hoy para el jefe: por día o por semana, con eficiencia y calidad',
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
                'version_name' => '1.57',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV157.apk',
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
