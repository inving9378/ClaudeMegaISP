<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2178 — pérdida de la fusión (pigtail) de cada hilo colocado en un puerto trasero, en dB. Aditiva y nula: sin dato =
 * «estimada» con el valor del organizador o del catálogo. Se va con la asignación (al quitar el hilo, la fusión ya no existe).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_asignaciones_hilo') && ! Schema::hasColumn('mapared_asignaciones_hilo', 'perdida_fusion_db')) {
            Schema::table('mapared_asignaciones_hilo', function (Blueprint $table) {
                $table->decimal('perdida_fusion_db', 4, 2)->unsigned()->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_asignaciones_hilo', 'perdida_fusion_db')) {
            Schema::table('mapared_asignaciones_hilo', function (Blueprint $table) {
                $table->dropColumn('perdida_fusion_db');
            });
        }
    }
};
