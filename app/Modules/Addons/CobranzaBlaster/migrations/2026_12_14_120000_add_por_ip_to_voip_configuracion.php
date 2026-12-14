<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-14 (Irving) — la línea de Campañas/Blaster puede entrar por IP, sin contraseña.
 *
 * La línea de Blaster es aparte de las troncales de VoIP: sale por la IP privada de la central y el
 * NAT la lleva a la IP que reconoce el proveedor, sin contraseña. Hasta hoy la línea siempre llevaba cuenta con contraseña y «Probar conexión» exigía que
 * Asterisk la tuviera registrada, así que una línea por IP salía «No va a poder llamar».
 * - `por_ip`: true = sin contraseña ni registro (Asterisk llama sin cuenta). Por omisión false:
 *   las líneas que ya existen siguen igual.
 *
 * Solo agrega una columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('voip_configuracion', 'por_ip')) {
            Schema::table('voip_configuracion', function (Blueprint $t) {
                $t->boolean('por_ip')->default(false)->after('sip_secret');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('voip_configuracion', 'por_ip')) {
            Schema::table('voip_configuracion', function (Blueprint $t) {
                $t->dropColumn('por_ip');
            });
        }
    }
};
