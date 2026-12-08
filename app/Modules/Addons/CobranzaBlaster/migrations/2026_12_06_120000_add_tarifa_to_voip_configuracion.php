<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-06 (pedido de Irving) — cuánto saldo consume cada llamada de campaña.
 *
 * El proveedor cobra el tiempo hablado (desde que contestan). El sistema no tenía la tarifa en
 * ningún lado; aquí se guarda la de la troncal de Campañas:
 * - `tarifa_minuto`: pesos por minuto. Vacía = no se calcula el costo (el Dashboard lo dice).
 * - `tarifa_cobro_segundos`: de cuánto en cuánto cobra el proveedor. 60 = minuto completo
 *   (1:05 se cobra como 2 minutos), 1 = por segundo.
 *
 * Solo agrega columnas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voip_configuracion', function (Blueprint $t) {
            if (! Schema::hasColumn('voip_configuracion', 'tarifa_minuto')) {
                $t->decimal('tarifa_minuto', 10, 4)->nullable();
            }
            if (! Schema::hasColumn('voip_configuracion', 'tarifa_cobro_segundos')) {
                $t->unsignedSmallInteger('tarifa_cobro_segundos')->default(60);
            }
        });
    }

    public function down(): void
    {
        Schema::table('voip_configuracion', function (Blueprint $t) {
            foreach (['tarifa_cobro_segundos', 'tarifa_minuto'] as $col) {
                if (Schema::hasColumn('voip_configuracion', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
