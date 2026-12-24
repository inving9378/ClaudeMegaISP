<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3337 — entrada de la caja (mapared_layers_routes.id) en la que se midió el hilo. Aditiva y opcional. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_fiber_power_readings') && ! Schema::hasColumn('mapared_fiber_power_readings', 'entrada_id')) {
            Schema::table('mapared_fiber_power_readings', function (Blueprint $table) {
                $table->unsignedBigInteger('entrada_id')->nullable()->after('fiber_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_fiber_power_readings', 'entrada_id')) {
            Schema::table('mapared_fiber_power_readings', fn (Blueprint $table) => $table->dropColumn('entrada_id'));
        }
    }
};
