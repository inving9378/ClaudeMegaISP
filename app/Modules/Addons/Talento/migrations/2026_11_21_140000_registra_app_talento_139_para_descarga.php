<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.39 disponible para descarga (21-nov-2026, pedidos de Irving y de David): lo que se ve y se hace en
 * la app sigue el puesto más los permisos «App de campo» del rol (perfil app{ordenes,mapa,prospectos}); el vendedor
 * prospecta desde la app (pestaña Prospectos, /talento/api/mis-prospectos); el técnico pide cancelar una orden y el
 * supervisor la aprueba o la rechaza; «Órdenes del día» y «Mi historial».
 *
 * Viaja en la misma versión que su servidor. El APK se sirve desde dev.meganett.com.mx/downloads, como la 1.38;
 * aquí solo se registra la versión con sus novedades delante de las de la 1.38. Si ya hay una versión igual o más
 * nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 139;
    private const TAMANO = 56675930;

    private const NOVEDADES = [
        '- Vendedores: nueva pestaña «Prospectos» para dar de alta a tus prospectos y ver tu lista; tócalos para llamarles o escribirles por WhatsApp',
        '- Lo que ves en la app sigue los permisos de tu rol: si te dan «Órdenes» o «Mapa», te aparecen aunque tu puesto no sea técnico',
        '- «Cancelar orden»: si no se puede hacer, eliges el motivo y escribes qué pasó; tu supervisor la aprueba (se elimina) o te la regresa, y mientras tanto sale de tu lista',
        '- Arriba de «Hoy» dice «Órdenes del día», y la pestaña «Órdenes» ahora se llama «Mi historial»',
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
                'version_name' => '1.39',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV139.apk',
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
