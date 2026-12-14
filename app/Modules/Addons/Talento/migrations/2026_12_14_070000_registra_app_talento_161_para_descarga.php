<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.61 disponible para descarga (12-dic-2026): pestaña «Cobertura» (el Mapa de red solo para consultar,
 * también para los vendedores) y el mapa de trabajo de planta externa aparte, con la red apagada de fondo, para no
 * llenar de marcadores el Mapa de red.
 *
 * Viaja con su servidor (PermisosApp 'cobertura', MapaCampoService::veCobertura y es_planta_externa en /me). El APK
 * se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 161;
    private const TAMANO = 56932582;

    private const NOVEDADES = [
        '- Nueva pestaña «Cobertura»: la red para consultar dónde hay servicio, también para los vendedores',
        '- Planta externa trabaja en su propia pestaña, con la red apagada de fondo (se prende en «Capas y colores»)',
        '- Lo de la 1.60: la cobertura en el mapa y las cajas cercanas a tus órdenes abiertas',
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
                'version_name' => '1.61',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV161.apk',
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
