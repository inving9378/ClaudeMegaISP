<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.45 disponible para descarga (26-nov-2026, pedido del jefe de planta externa): carpetas con nombre
 * que se prenden y apagan, la ruta a seguir dibujada y medida, «Mandar a mi gente» (una orden por pin) y lo validado
 * fuera del mapa.
 *
 * Viaja en la misma versión que su servidor (POST /talento/api/carpetas/{id}/ruta y las rutas en /mapa/ordenes). El
 * APK se sirve desde dev.meganett.com.mx/downloads, como la 1.44; aquí solo se registra la versión con sus novedades
 * delante de las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 145;
    private const TAMANO = 56772806;

    private const NOVEDADES = [
        '- Mapa: carpetas con nombre; eliges en cuál caen los pines nuevos y cada una se prende o se apaga en el mapa',
        '- Mapa: lo ya validado sale del mapa y se queda en su carpeta; «Ver solo esta» lo muestra como prueba',
        '- Mapa: dibuja en la carpeta la ruta a seguir y la app la mide; quien recibe las órdenes la ve en su mapa',
        '- Mapa: «Mandar a mi gente» saca una orden por cada pin de la carpeta, en el lugar del pin',
        '- Crear orden: el tipo sale ya en la carpeta del pin, con Mantenimiento preventivo y correctivo',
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
                'version_name' => '1.45',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV145.apk',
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
