<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.46 disponible para descarga (27-nov-2026, pedido de David): el equipo de la orden en «Mi día» y en
 * el detalle, como lo muestra la web desde #1200 Fase E4.
 *
 * Viaja en la misma versión que su servidor (`equipo_trabajo` en /talento/api/ots/hoy y /talento/api/ots/{id}). El
 * APK se sirve desde dev.meganett.com.mx/downloads, como la 1.45; aquí solo se registra la versión con sus novedades
 * delante de las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 146;
    private const TAMANO = 56773938;

    private const NOVEDADES = [
        '- Órdenes: en «Mi día» la orden en equipo dice con qué equipo y cuántas personas la hacen',
        '- Órdenes: el detalle trae «Equipo de trabajo» con el líder y los compañeros, y te marca a ti',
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
                'version_name' => '1.46',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV146.apk',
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
