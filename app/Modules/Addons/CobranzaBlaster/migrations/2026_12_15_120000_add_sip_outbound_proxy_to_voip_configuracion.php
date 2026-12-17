<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-15 — proxy de salida de la línea de Campañas/Blaster.
 *
 * El proveedor puede pedir que las llamadas salgan por un proxy (en Servnet, el que cambia el número
 * que se muestra en cada llamada): la llamada va dirigida al servidor de la cuenta, que es quien pide
 * la contraseña, pero se manda al proxy. Asterisk lo lleva en `outbound_proxy` de la línea.
 * - `sip_outbound_proxy`: «servidor» o «servidor:puerto»; null = sin proxy (como hasta hoy).
 *
 * Solo agrega una columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('voip_configuracion', 'sip_outbound_proxy')) {
            Schema::table('voip_configuracion', function (Blueprint $t) {
                $t->string('sip_outbound_proxy', 255)->nullable()->after('sip_fromdomain');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('voip_configuracion', 'sip_outbound_proxy')) {
            Schema::table('voip_configuracion', function (Blueprint $t) {
                $t->dropColumn('sip_outbound_proxy');
            });
        }
    }
};
