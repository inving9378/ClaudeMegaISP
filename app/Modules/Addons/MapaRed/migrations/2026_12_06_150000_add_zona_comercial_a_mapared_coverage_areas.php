<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2529 (Z1) — «Zona de cobertura» comercial sobre la cobertura declarada (MR-22).
 * Aditiva: agrega solo las columnas que falten; el down quita solo esas.
 *  - color: hex del contorno (#RRGGBB).
 *  - estado: con_servicio | en_construccion | sin_servicio.
 *  - publicada: false = borrador (solo lo ve quien administra).
 *  - origen_region_id: id de la región del árbol (mapared_layers) de la que se copió; sirve para
 *    que la copia no duplique. No es llave foránea: la región original no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_coverage_areas', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_coverage_areas', 'color')) {
                $table->string('color', 9)->nullable()->after('polygon');
            }
            if (! Schema::hasColumn('mapared_coverage_areas', 'estado')) {
                $table->string('estado', 20)->default('con_servicio')->after('color');
            }
            if (! Schema::hasColumn('mapared_coverage_areas', 'publicada')) {
                $table->boolean('publicada')->default(false)->after('estado');
            }
            if (! Schema::hasColumn('mapared_coverage_areas', 'origen_region_id')) {
                $table->unsignedBigInteger('origen_region_id')->nullable()->after('publicada');
                $table->index('origen_region_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_coverage_areas', function (Blueprint $table) {
            if (Schema::hasColumn('mapared_coverage_areas', 'origen_region_id')) {
                $table->dropIndex(['origen_region_id']);
                $table->dropColumn('origen_region_id');
            }
            foreach (['publicada', 'estado', 'color'] as $col) {
                if (Schema::hasColumn('mapared_coverage_areas', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
