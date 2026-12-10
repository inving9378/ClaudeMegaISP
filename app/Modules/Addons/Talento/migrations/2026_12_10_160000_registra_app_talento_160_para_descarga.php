<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.60 disponible para descarga (10-dic-2026): frenos del mapa (plática de la dirección). Salvo el jefe de
 * planta externa, el mapa muestra la cobertura de la red (un halo alrededor de cada caja, sin líneas) y, de las órdenes
 * abiertas, las cajas más cercanas y su zona mientras la orden siga abierta.
 *
 * Viaja con su servidor (MapaCampoService::redPara). El APK se sirve desde dev.meganett.com.mx/downloads; aquí solo se
 * registra la versión con sus novedades delante de las anteriores. Si ya hay una versión igual o más nueva
 * registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 160;
    private const TAMANO = 56926958;

    private const NOVEDADES = [
        '- El mapa muestra la cobertura de la red (la zona verde alrededor de cada caja), sin las líneas de fibra',
        '- Con una orden abierta ves las cajas más cercanas y su zona; al cerrarla dejan de salir',
        '- Lo de la 1.59: la jornada en el iconito de la barra azul, la comida, el aviso de fin y «Corregir» al cerrar',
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
                'version_name' => '1.60',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV160.apk',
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
