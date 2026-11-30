<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.50 disponible para descarga (30-nov-2026, pedido de Irving): la foto de evidencia se revisa en el
 * teléfono (oscura o borrosa pide otra), lleva el logo y los datos al pie, y el supervisor ve la potencia de la ONU.
 *
 * Viaja con su servidor (main de dev ceffa1739: PotenciaOnuService y potencia_onu en la revisión). El APK
 * se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 150;
    private const TAMANO = 56829446;

    private const NOVEDADES = [
        '- Fotos: si sale oscura o borrosa te pide tomarla otra vez',
        '- Fotos: logo de Meganet arriba y tus datos con las coordenadas al pie',
        '- Cámara con linterna y fotos de mejor calidad',
        '- Al cerrar una orden el sistema revisa la potencia de la ONU del cliente',
        '- Supervisor: ve la potencia leída de la ONU al revisar la orden',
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
                'version_name' => '1.50',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV150.apk',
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
