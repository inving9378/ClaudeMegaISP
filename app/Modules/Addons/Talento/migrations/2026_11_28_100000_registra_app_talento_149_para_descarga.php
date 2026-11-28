<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.49 disponible para descarga (28-nov-2026, pedido de David): «Iniciar mi día» en Hoy para todos y,
 * desde que se inicia el día, la ubicación del colaborador para su encargado (capa «Mi gente» del mapa).
 *
 * Viaja con su servidor (main de dev 93237ed15: /asistencia/ubicacion, /equipo/ubicaciones, ve_gente). El APK
 * se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 149;
    private const TAMANO = 56791474;

    private const NOVEDADES = [
        '- Hoy: «Iniciar mi día» y «Terminar mi día» arriba de tus órdenes, para todos',
        '- Con tu día iniciado, tu encargado ve tu ubicación en el mapa hasta que lo termines (aviso fijo en el teléfono)',
        '- Mapa: el encargado ve dónde va su gente que ya inició su día («Mi gente»)',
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
                'version_name' => '1.49',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV149.apk',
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
