<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.64 disponible para descarga (23-dic-2026): en Tiempos del equipo, la eficiencia de la semana ya no
 * cuenta las órdenes con reloj dudoso (el tiempo real es menor a la cuarta parte de lo estimado: se iniciaron al final)
 * y dice cuántas quedaron fuera, igual que en Puntos.
 *
 * Viaja con su servidor (TrayectosService::rango → eficiencia.reloj_dudoso); contra un servidor sin ese cambio la app
 * sigue funcionando y solo no muestra el aviso. Lleva también lo que la 1.63 recibió recompilada el 22-dic (abre directo
 * en producción, «Trabajadores activos» para administración), así que los teléfonos con una 1.63 vieja quedan al día.
 * El APK se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de
 * las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 164;
    private const TAMANO = 56945566;

    private const NOVEDADES = [
        '- Tiempos del equipo: la eficiencia de la semana ya no cuenta las órdenes con el reloj iniciado al final, y dice cuántas son',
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
                'version_name' => '1.64',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV164.apk',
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
