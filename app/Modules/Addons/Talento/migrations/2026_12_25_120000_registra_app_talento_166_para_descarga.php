<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.66 disponible para descarga (25-dic-2026). En planta externa, «la única forma en que no debe contar
 * es que se cierre el día»:
 * - el trayecto ya no se termina a mano: «Hoy» no muestra «Terminar» y dice que se detiene al iniciar o continuar una
 *   orden, al salir a comer o al terminar el día;
 * - durante la comida, «Hoy» no ofrece «Comenzar trayecto».
 *
 * Viaja con su servidor (TrayectosService: alIniciarDia, alPausar, alSalirAComer, alRegresarDeComer y
 * termina_a_mano en /trayectos/actual). Contra un servidor sin ese cambio, la app muestra «Terminar» como antes.
 * El APK se sirve desde dev.meganett.com.mx/downloads. Aquí solo se registra la versión, con sus novedades delante
 * de las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 166;
    private const TAMANO = 56946726;

    private const NOVEDADES = [
        '- Planta externa: el trayecto empieza solo al iniciar tu día, al cerrar o pausar una orden y al regresar de comer',
        '- Planta externa: el trayecto ya no se termina a mano; se detiene al iniciar o continuar una orden, al salir a comer o al terminar tu día',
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
                'version_name' => '1.66',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV166.apk',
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
