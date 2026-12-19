<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.63 disponible para descarga (pedidos del jefe de planta externa del 17-dic-2026):
 * - al armar una orden con varias personas, los auxiliares pueden ser de cualquier área (el líder sigue siendo del área);
 * - mapa en vista satélite y con giro (la brújula regresa el norte arriba);
 * - sin señal: lo que quedó en «Por subir» se sube solo al volver la señal, también con la app cerrada; una foto que el
 *   teléfono borró ya no atora la cola, y con señal débil cada intento de foto tiene más tiempo;
 * - puntos de la semana (horas estimadas de órdenes validadas, meta configurable) en la tarjeta de jornada y en Tiempos
 *   del equipo.
 *
 * Viaja con su servidor (TalentoOrdenEquiposController::otrasPersonas, GET /talento/api/tiempos/puntos y
 * /tiempos/mio → puntos); contra un servidor sin esos cambios la app sigue funcionando y solo no muestra esas partes.
 * El APK se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de
 * las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 163;
    private const TAMANO = 56945210;

    private const NOVEDADES = [
        '- Al armar una orden con varias personas ya puedes elegir auxiliares de otras áreas',
        '- El mapa se puede ver en satélite y girar con dos dedos; la brújula regresa el norte arriba',
        '- Sin señal: tus fotos y cambios se suben solos cuando vuelve la señal, aunque la app esté cerrada',
        '- Ves tus puntos de la semana (horas de tus órdenes validadas) en tu tarjeta de jornada',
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
                'version_name' => '1.63',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV163.apk',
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
