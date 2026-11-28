<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.36 disponible para descarga (19-nov-2026, plática con el encargado de planta externa):
 * pestaña «Mapa» con la red para ver, las órdenes como pines de color y los pines que el técnico manda al
 * encargado en una carpeta.
 *
 * Viaja en la misma versión que su servidor: el mapa lee GET /talento/api/mapa/red y /mapa/ordenes, y los
 * pines van a /talento/api/carpetas. El APK se sirve desde dev.meganett.com.mx/downloads, como la 1.35;
 * aquí solo se registra la versión con sus novedades delante de las de la 1.35. Si ya hay una versión
 * igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 136;
    private const TAMANO = 56646982;

    private const NOVEDADES = [
        '- Nueva pestaña «Mapa»: ves la red de fibra (rutas, cajas, empalmes y postes) para ubicarte; solo para ver',
        '- Tus órdenes salen en el mapa con el color de su prioridad (urgente rojo, media naranja, baja azul); en proceso en amarillo y hechas en verde. Tócalas para abrirlas',
        '- Deja presionado el mapa donde veas algo mal para poner un pin: qué encontraste, qué está mal y una foto si quieres',
        '- Los pines se juntan en una carpeta que envías al encargado; en «Mis carpetas» ves si ya salió una orden de cada pin',
        '- Si tu cuenta no puede entrar a la app, te dice por qué',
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
                'version_name' => '1.36',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV136.apk',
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
