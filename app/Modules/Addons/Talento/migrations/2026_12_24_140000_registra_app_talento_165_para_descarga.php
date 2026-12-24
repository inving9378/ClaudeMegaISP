<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.65 disponible para descarga (24-dic-2026), para planta externa:
 * - al crear una orden desde un pin, una carpeta o una ruta, el tiempo estimado es obligatorio (de él salen los puntos);
 * - al cerrar una orden, el trayecto a la siguiente ya empezó solo: la app lo avisa en lugar de preguntar
 *   «¿Comenzar trayecto?», y se detiene al darle «Iniciar» al llegar.
 *
 * Viaja con su servidor (TrayectosService::alCerrarOrden, estimado obligatorio en TalentoWorkOrderController y
 * OrdenPendienteService). Contra un servidor sin ese cambio, la app sigue funcionando: pide el estimado y vuelve a
 * preguntar «¿Comenzar trayecto?».
 * El APK se sirve desde dev.meganett.com.mx/downloads. Aquí solo se registra la versión, con sus novedades delante
 * de las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 165;
    private const TAMANO = 56946382;

    private const NOVEDADES = [
        '- Planta externa: al crear una orden desde un pin, una carpeta o una ruta, el tiempo estimado es obligatorio',
        '- Planta externa: al cerrar una orden, el trayecto a la siguiente empieza solo y se detiene al darle «Iniciar» al llegar',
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
                'version_name' => '1.65',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV165.apk',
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
