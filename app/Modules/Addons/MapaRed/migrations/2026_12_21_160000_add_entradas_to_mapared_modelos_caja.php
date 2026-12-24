<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3275 (F1 de #3250) — entradas que trae cada modelo de caja. Vacío = 6. Solo aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_modelos_caja', 'entradas')) {
            Schema::table('mapared_modelos_caja', function (Blueprint $table) {
                $table->unsignedTinyInteger('entradas')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_modelos_caja', 'entradas')) {
            Schema::table('mapared_modelos_caja', fn (Blueprint $table) => $table->dropColumn('entradas'));
        }
    }
};
