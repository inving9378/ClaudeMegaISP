<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.53 disponible para descarga (2-dic-2026, David): en la revisión de la orden, la tarjeta «Potencia de la
 * ONU» muestra también la subida (lo que recibe la OLT) con su límite.
 *
 * Viaja con su servidor (main de dev 79030ba42: PotenciaOnuService con la subida). El APK se sirve desde
 * dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las anteriores. Si ya hay
 * una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 153;
    private const TAMANO = 56865106;

    private const NOVEDADES = [
        '- Supervisor: la potencia de la ONU con la bajada y la subida, y cuál salió fuera',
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
                'version_name' => '1.53',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV153.apk',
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
