<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.59 disponible para descarga (10-dic-2026): registro de jornada (plática de la dirección). Ya iniciado
 * el día, la jornada queda en un iconito de la barra azul de «Hoy» (salir y regresar de comer, terminar mi día), a las
 * 9 h de la entrada suena «Termina tu jornada», y al cerrar una orden bloqueada por la potencia se corrige ahí mismo.
 *
 * Viaja con su servidor (comida en talento_attendances, /asistencia/comida/*, aviso_fin en /asistencia/hoy y
 * /avisos). El APK se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades
 * delante de las anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 159;
    private const TAMANO = 56924354;

    private const NOVEDADES = [
        '- Ya iniciado tu día, la jornada queda en un iconito de la barra azul: salir y regresar de comer y «Terminar mi día»',
        '- A las 9 horas de tu entrada te suena «Termina tu jornada» (y otra vez a los 10 minutos); puedes terminar antes',
        '- Si una orden no se deja cerrar por la potencia, «Corregir» te lleva a tomar otra vez la lectura',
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
                'version_name' => '1.59',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV159.apk',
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
