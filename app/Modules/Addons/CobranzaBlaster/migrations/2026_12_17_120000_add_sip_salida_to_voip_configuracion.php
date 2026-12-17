<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-17 — por qué IP sale la línea de Campañas/Blaster.
 *
 * - `privada` (como hasta hoy): sale por la IP privada de la central y el router la convierte en la IP
 *   pública que el proveedor tiene autorizada.
 * - `publica`: sale por la IP pública de la central (el transporte de los teléfonos de fuera,
 *   ASTERISK_BIND_EXTERNO), con la señalización y el audio.
 * No cambia a dónde va la llamada, ni con qué cuenta se autentica, ni el proxy de salida.
 *
 * Solo agrega una columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('voip_configuracion', 'sip_salida')) {
            Schema::table('voip_configuracion', function (Blueprint $t) {
                $t->string('sip_salida', 10)->default('privada')->after('sip_outbound_proxy');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('voip_configuracion', 'sip_salida')) {
            Schema::table('voip_configuracion', function (Blueprint $t) {
                $t->dropColumn('sip_salida');
            });
        }
    }
};
