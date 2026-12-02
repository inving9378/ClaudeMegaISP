<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 30-nov-2026: la potencia de la ONU comparada contra su caja del Mapa de Red (ReferenciaCajaService). Aditiva. */
return new class extends Migration
{
    private const COLUMNAS = ['caja_layer_id', 'caja_ref_dbm', 'caja_fuente', 'caja_dif_db'];

    public function up(): void
    {
        if (! Schema::hasTable('talento_orden_potencia_onu') || Schema::hasColumn('talento_orden_potencia_onu', 'caja_layer_id')) {
            return;
        }
        Schema::table('talento_orden_potencia_onu', function (Blueprint $t) {
            $t->unsignedBigInteger('caja_layer_id')->nullable();
            $t->decimal('caja_ref_dbm', 6, 2)->nullable();   // lo que debería recibir de su caja
            $t->string('caja_fuente', 10)->nullable();       // esperada | medida
            $t->decimal('caja_dif_db', 5, 2)->nullable();    // cuánto recibe de menos (+) o de más (−)
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('talento_orden_potencia_onu')) {
            Schema::table('talento_orden_potencia_onu', function (Blueprint $t) {
                foreach (self::COLUMNAS as $c) {
                    if (Schema::hasColumn('talento_orden_potencia_onu', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
    }
};
