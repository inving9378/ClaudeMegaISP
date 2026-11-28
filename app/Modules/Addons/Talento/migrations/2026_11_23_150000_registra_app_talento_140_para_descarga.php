<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.40 disponible para descarga (23-nov-2026, David): la app funciona sin señal y sube lo hecho al volver
 * la conexión (adaptador offline/motor.js; el servidor no repite reintentos con X-Idempotencia y guarda la hora real
 * con X-Hecho-En); planta externa graba la ruta del recorrido con sus paradas (#1313) tras aceptar el aviso de
 * ubicación (#1314).
 *
 * Viaja en la misma versión que su servidor. El APK se sirve desde dev.meganett.com.mx/downloads, como la 1.39;
 * aquí solo se registra la versión con sus novedades delante de las de la 1.39. Si ya hay una versión igual o más
 * nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 140;
    private const TAMANO = 56737762;

    private const NOVEDADES = [
        '- Sin señal la app sigue funcionando: ves tus órdenes, tomas fotos, inicias y terminas, pones pines y marcas entrada o salida; todo se sube solo al volver la señal, con la hora en que lo hiciste',
        '- Arriba de las pestañas ves si estás sin señal o cuántas cosas faltan por subir; tócalo para ver «Por subir» y reintentar o descartar lo que el servidor no aceptó',
        '- Planta externa: «Iniciar recorrido» en el mapa graba tu ruta aunque apagues la pantalla, con una notificación fija, y marca las paradas de más de 4 minutos; «Terminar» la detiene',
        '- La carpeta se envía al encargado con la ruta grabada aunque no tenga pines',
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
                'version_name' => '1.40',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV140.apk',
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
