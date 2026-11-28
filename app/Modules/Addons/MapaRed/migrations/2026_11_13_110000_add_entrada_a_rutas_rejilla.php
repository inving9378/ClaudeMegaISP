<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1400 (M-S4) — una ruta persistida por M-S2 es una «troncal» cuando nace de una entrada del site.
 * Aditiva: solo agrega `entrada_id` (referencia blanda a mapared_site_entradas.id).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_rutas_rejilla') && ! Schema::hasColumn('mapared_rutas_rejilla', 'entrada_id')) {
            Schema::table('mapared_rutas_rejilla', function (Blueprint $table) {
                $table->unsignedBigInteger('entrada_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_rutas_rejilla', 'entrada_id')) {
            Schema::table('mapared_rutas_rejilla', function (Blueprint $table) {
                $table->dropColumn('entrada_id');
            });
        }
    }
};
