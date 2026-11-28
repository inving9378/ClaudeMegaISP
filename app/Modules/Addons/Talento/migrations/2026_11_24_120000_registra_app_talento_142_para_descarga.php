<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.42 disponible para descarga (24-nov-2026, plática Irving–David): las secciones de Talento en una
 * cuadrícula de tres en tres con solo las que le tocan a la persona, y la versión instalada a la vista (encabezado y
 * Dispositivos, con «Actualizar» cuando ya salió una nueva).
 *
 * Viaja en la misma versión que su servidor (/me → secciones, SeccionesApp). El APK se sirve desde
 * dev.meganett.com.mx/downloads, como la 1.41; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 142;
    private const TAMANO = 56740886;

    private const NOVEDADES = [
        '- Talento: todas las secciones a la vista, de tres en tres; al abrir una se recogen en una barra',
        '- Talento: solo te salen las secciones que son tuyas',
        '- La versión instalada se ve arriba y en Dispositivos, con «Actualizar» si ya salió una nueva',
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
                'version_name' => '1.42',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV142.apk',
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
