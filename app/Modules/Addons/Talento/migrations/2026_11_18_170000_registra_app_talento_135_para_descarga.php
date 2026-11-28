<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App de campo 1.35 disponible para descarga (18-nov-2026, la otra parte de la plática Irving–David):
 * la app abre en «Hoy» (lo que hay que hacer hoy y lo atrasado; lo terminado sale de ahí) y Órdenes es
 * lo ya hecho que falta por pagar, con un historial por semana.
 *
 * Viaja en la misma versión que su servidor: Órdenes lee GET /talento/api/ots/por-pagar y /ots/semanas.
 * El APK se sirve desde dev.meganett.com.mx/downloads, como la 1.34; aquí solo se registra la versión,
 * que es lo que leen la tarjeta de descarga de la ficha (Dispositivos) y el aviso de actualización de la
 * app. Si ya hay una versión igual o más nueva registrada, no hace nada.
 */
return new class extends Migration
{
    private const CODIGO = 135;

    public function up(): void
    {
        if (! Schema::hasTable('talento_app_releases')
            || DB::table('talento_app_releases')->where('version_code', '>=', self::CODIGO)->exists()) {
            return;
        }

        DB::transaction(function () {
            DB::table('talento_app_releases')->where('active', true)->update(['active' => false, 'updated_at' => now()]);
            DB::table('talento_app_releases')->insert([
                'version_name' => '1.35',
                'version_code' => self::CODIGO,
                'apk_url' => 'https://dev.meganett.com.mx/downloads/meganetV135.apk',
                'file_size' => 56602290,
                'changelog' => implode("\n", [
                    '- La app abre en «Hoy»: lo que tienes que hacer hoy y lo atrasado. Lo que terminas pasa a Órdenes',
                    '- Órdenes es lo que ya hiciste y falta por pagar: lo que espera validación y lo validado de cada semana, con sus puntos. Al pagarse la semana pasa al Historial',
                    '- Historial por semana: cuántas órdenes, si ya se pagó y el detalle de cada una',
                    '- Evidencias más rápidas: «Guardar» ya no espera a que suba la foto y te pasa a la siguiente obligatoria; la ubicación ya está lista al tomar la foto',
                    '- Si una foto no se subió, queda arriba para reintentarla o tomar otra',
                    '- Si revisas órdenes: al validar o devolver pasas directo a la siguiente, las fotos se pasan con flechas y, si tu regla lo pide, calificas el trabajo de 1 a 5',
                    '- Material por pieza (cinchos, hebillas, remates…): se anota en piezas enteras y, cuando validan la orden, sale de tu material',
                    '- El supervisor ve en «Revisar orden» cuánto salió de la custodia y si faltó algo',
                    '- Si revisas órdenes de tu equipo: en Mi día ves cuántas esperan tu revisión; las abres, ves las fotos y los datos, y las validas o se las devuelves al técnico con una nota',
                    '- Aviso en el teléfono cuando tu equipo termina una orden o corrige una que devolviste',
                    '- Órdenes de planta externa: en «Datos de la orden» llenas lo que pide la plantilla (con «Usar mi ubicación» para las coordenadas) y anotas el material que usaste',
                    '- Tu supervisor revisa la orden que terminas; si algo no quedó bien te la devuelve con una nota: la corriges y la vuelves a completar',
                    '- Si pide una corrección en una orden ya validada, la ves en Mi día con el motivo; subes las fotos y se la envías',
                    '- Lectura dBm, Speedtest y Foto después aceptan varias fotos',
                    '- En Evidencias ves las fotos que ya tomaste; si una salió mal, la quitas y tomas otra',
                    '- Nuevo color azul',
                    '- Fotos de la evidencia en el detalle de la orden; tócalas para verlas en grande',
                    '- Globo en Mi día con las órdenes pendientes',
                    '- «El cliente canceló» al reportar que no se pudo completar: la orden pasa a tu supervisor',
                    '- Calendario de órdenes',
                    '- Órdenes atrasadas en Mi día y botón para reprogramar',
                ]),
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
