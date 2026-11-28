<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2060 — liga un cable con la ruta dibujada de la que nació (referencia blanda a mapared_layers.id). Aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_cables') && ! Schema::hasColumn('mapared_cables', 'ruta_layer_id')) {
            Schema::table('mapared_cables', function (Blueprint $table) {
                $table->unsignedBigInteger('ruta_layer_id')->nullable()->unique('mapared_cables_ruta_layer_unico');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_cables', 'ruta_layer_id')) {
            Schema::table('mapared_cables', function (Blueprint $table) {
                $table->dropUnique('mapared_cables_ruta_layer_unico');
                $table->dropColumn('ruta_layer_id');
            });
        }
    }
};
