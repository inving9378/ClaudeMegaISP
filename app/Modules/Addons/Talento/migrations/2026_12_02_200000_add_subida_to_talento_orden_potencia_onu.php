<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 2-dic-2026: la subida de la ONU (lo que la OLT recibe, 1310 nm) y el límite con que se comparó. Aditiva. */
return new class extends Migration
{
    private const COLUMNAS = ['dbm_subida', 'limite_subida_dbm'];

    public function up(): void
    {
        if (! Schema::hasTable('talento_orden_potencia_onu') || Schema::hasColumn('talento_orden_potencia_onu', 'dbm_subida')) {
            return;
        }
        Schema::table('talento_orden_potencia_onu', function (Blueprint $t) {
            $t->decimal('dbm_subida', 6, 2)->nullable()->after('limite_dbm');
            $t->decimal('limite_subida_dbm', 6, 2)->nullable()->after('dbm_subida');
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
