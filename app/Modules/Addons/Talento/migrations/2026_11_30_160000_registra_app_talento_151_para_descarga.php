<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.51 disponible para descarga (30-nov-2026, David e Irving): «Medir velocidad» en el cierre (la lee el
 * MikroTik del cliente) y, para el supervisor, los avisos de la evidencia, la velocidad medida y la potencia contra su caja.
 *
 * Viaja con su servidor (main de dev 9818f4e71: VelocidadClienteService, avisos_evidencia y la caja en potencia_onu). El APK
 * se sirve desde dev.meganett.com.mx/downloads; aquí solo se registra la versión con sus novedades delante de las
 * anteriores. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 151;
    private const TAMANO = 56836966;

    private const NOVEDADES = [
        '- Cierre: «Medir velocidad» con el teléfono en el WiFi del cliente; se mide en su línea',
        '- Supervisor: avisos de la evidencia (foto, ubicación, velocidad…) al revisar la orden',
        '- Supervisor: la velocidad medida y la potencia de la ONU contra su caja',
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
                'version_name' => '1.51',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV151.apk',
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
