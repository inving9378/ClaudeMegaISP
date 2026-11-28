<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.38 disponible para descarga (20-nov-2026): el encargado de planta externa revisa desde la app
 * los pines que le mandan (saca la orden o los descarta) y ve las órdenes de todo planta externa en el mapa.
 *
 * Viaja en la misma versión que su servidor (/talento/api/pines y puede_revisar_pines en el perfil). El APK se
 * sirve desde dev.meganett.com.mx/downloads, como la 1.37; aquí solo se registra la versión con sus novedades
 * delante de las de la 1.37. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 138;
    private const TAMANO = 56664450;

    private const NOVEDADES = [
        '- Encargado: en tu mapa salen con un «!» los pines que te mandan; tócalos para ver la foto y sacar la orden (tipo, prioridad, a quién y qué día) o descartarlos',
        '- Encargado: ves las órdenes de todo planta externa; la pestaña Mapa marca cuántos pines esperan tu revisión',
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
                'version_name' => '1.38',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV138.apk',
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
