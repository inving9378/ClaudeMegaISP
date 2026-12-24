<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3278 (F4 de #3250) — número que tenía la entrada antes de renumerar (etiqueta en campo). Solo aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_layers_routes', 'input_anterior')) {
            Schema::table('mapared_layers_routes', function (Blueprint $table) {
                $table->unsignedInteger('input_anterior')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_layers_routes', 'input_anterior')) {
            Schema::table('mapared_layers_routes', fn (Blueprint $table) => $table->dropColumn('input_anterior'));
        }
    }
};
