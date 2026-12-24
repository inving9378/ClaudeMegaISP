<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3228 — modelo de caja elegido en «Apariencia en el mapa» (id fijo del catálogo; #3229 crea la tabla).
 * Solo aditiva, sin llave foránea todavía y sin backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('mapared_layers', 'modelo_caja_id')) {
            return;
        }

        Schema::table('mapared_layers', function (Blueprint $table) {
            $table->unsignedBigInteger('modelo_caja_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('mapared_layers', 'modelo_caja_id')) {
            return;
        }

        Schema::table('mapared_layers', function (Blueprint $table) {
            $table->dropIndex(['modelo_caja_id']);
            $table->dropColumn('modelo_caja_id');
        });
    }
};
