<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.48 disponible para descarga (27-nov-2026, pedido del jefe de planta externa por David): asignar la
 * orden del pin a varias personas (o a todo planta externa), ver a quién se asignó y quién la cerró, abrir las órdenes
 * de su gente solo para ver, y archivar o renombrar carpetas.
 *
 * Viaja con su servidor (main de dev 10c4e9431: carpetas archivadas, completed_by, solo_ver, varias_personas). El APK
 * se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 148;
    private const TAMANO = 56784870;

    private const NOVEDADES = [
        '- Mapa: «Asignar orden de trabajo» (antes «Mandar a mi gente») a una persona o a varias de planta externa a la vez',
        '- Mapa: el pin dice a quién se asignó la orden y quién la cerró; el encargado abre las órdenes de su gente para ver cómo van',
        '- Mapa: a las carpetas se les cambia el nombre y se archivan sin borrar nada («Ver archivadas»)',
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
                'version_name' => '1.48',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV148.apk',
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
