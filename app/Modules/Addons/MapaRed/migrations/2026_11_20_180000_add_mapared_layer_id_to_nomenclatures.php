<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1929 (Nomenclatura automática 2/6) — liga cada fila del catálogo `nomenclatures` con la caja de segundo nivel
 * (`mapared_layers`, dialog service_box) que la generó. Aditiva y nullable: las filas existentes quedan sin caja.
 * Sin FK a propósito: al borrar la caja la fila sigue existiendo (la nomenclatura nunca se reutiliza).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('nomenclatures', 'mapared_layer_id')) {
            Schema::table('nomenclatures', function (Blueprint $table) {
                $table->unsignedBigInteger('mapared_layer_id')->nullable()->after('client_id');
                $table->index('mapared_layer_id', 'nomenclatures_mapared_layer_id_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('nomenclatures', 'mapared_layer_id')) {
            Schema::table('nomenclatures', function (Blueprint $table) {
                $table->dropIndex('nomenclatures_mapared_layer_id_index');
                $table->dropColumn('mapared_layer_id');
            });
        }
    }
};
