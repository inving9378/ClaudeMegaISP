<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2430 (drop B1) — aditiva: unidad de medida del artículo de inventario (pieza|metro) y metros ya
 * descontados de inventario en el drop (idempotencia del descuento). La longitud del drop vive solo en
 * `mapared_drops.longitud_m` (#2428): no se guarda otra copia en `mapared_enlaces_servicio`.
 *
 * Corre después de la tabla de #2428 (200000 < 200100). Se llamaba 190000 y corría antes; se renombró antes
 * de aplicarse en ninguna base.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inventory_items', 'unidad')) {
            Schema::table('inventory_items', function (Blueprint $t) {
                $t->string('unidad', 20)->default('pieza');
            });
        }
        if (Schema::hasTable('mapared_drops') && ! Schema::hasColumn('mapared_drops', 'fibra_descontada_m')) {
            Schema::table('mapared_drops', function (Blueprint $t) {
                $t->unsignedInteger('fibra_descontada_m')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ([['mapared_drops', 'fibra_descontada_m'], ['inventory_items', 'unidad']] as [$tabla, $col]) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $col)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
