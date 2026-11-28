<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2013 (tramo c de #2010) — distancia aproximada (m) del corte de un hilo en la caja. Aditiva, nula. */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_caja_hilos', 'corte_distancia_m')) {
            Schema::table('mapared_caja_hilos', function (Blueprint $t) {
                $t->decimal('corte_distancia_m', 10, 2)->nullable()->after('perdida_db');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_caja_hilos', 'corte_distancia_m')) {
            Schema::table('mapared_caja_hilos', function (Blueprint $t) {
                $t->dropColumn('corte_distancia_m');
            });
        }
    }
};
