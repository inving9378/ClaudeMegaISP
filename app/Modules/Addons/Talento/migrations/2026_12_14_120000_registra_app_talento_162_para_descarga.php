<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.62 disponible para descarga (14-dic-2026): a quien está al frente de planta externa (el supervisor del
 * área, sea quien sea) le llega una notificación por cada pin nuevo de su gente, desde que se crea; tocarla abre el pin
 * para sacar la orden, cerrarlo o descartarlo. Y el técnico ve en el mapa la red a 300 m de sus órdenes abiertas
 * (MapaCampoService::redPara; la app solo cambia la leyenda).
 *
 * Viaja con su servidor (GET /talento/api/avisos → pines; EvaluacionHallazgosService::avisosPara). El APK se sirve desde
 * dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las anteriores. Si ya hay
 * una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 162;
    private const TAMANO = 56933170;

    private const NOVEDADES = [
        '- Al jefe de planta externa le llega un aviso por cada pin nuevo de su gente; al tocarlo abre el pin',
        '- El jefe ve los pines desde que se ponen, sin esperar a que manden la carpeta',
        '- En el mapa ves la red (cajas, postes y fibra) a 300 m de tus órdenes abiertas',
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
                'version_name' => '1.62',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV162.apk',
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
