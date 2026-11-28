<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.47 disponible para descarga (27-nov-2026, comentario de Irving por David: «los banderines de arriba
 * se mueven de lado a lado y la gente no lo entiende, debe estar más a la mano»). En Talento las secciones van por
 * grupos (General, Dinero, Campo, Ficha), uno encima del otro, y las pestañas de Compensación ya no se deslizan.
 *
 * Solo cambia la app; no trae servidor nuevo. El APK se sirve desde dev.meganett.com.mx/downloads, como la 1.46; aquí
 * solo se registra la versión con sus novedades delante de las anteriores. Si ya hay una versión igual o más nueva
 * registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 147;
    private const TAMANO = 56774602;

    private const NOVEDADES = [
        '- Talento: las secciones van por grupos (General, Dinero, Campo y Ficha), una encima de otra y todas a la vista',
        '- Talento: las pestañas de Compensación ya no se deslizan de lado a lado',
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
                'version_name' => '1.47',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV147.apk',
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
