<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2231 — color real del splitter: «blanco» (todos los existentes) o «pintado»; en pintado cada puerto de salida
 * puede guardar el color TIA-598 de su cola (1–12; nulo = el de su número). Solo aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_devices', 'color_splitter')) {
            Schema::table('mapared_devices', fn (Blueprint $t) => $t->string('color_splitter', 10)->default('blanco')->after('data'));
        }
        if (! Schema::hasColumn('mapared_devices_ports', 'color_cola')) {
            Schema::table('mapared_devices_ports', fn (Blueprint $t) => $t->unsignedTinyInteger('color_cola')->nullable()->after('data'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_devices', 'color_splitter')) {
            Schema::table('mapared_devices', fn (Blueprint $t) => $t->dropColumn('color_splitter'));
        }
        if (Schema::hasColumn('mapared_devices_ports', 'color_cola')) {
            Schema::table('mapared_devices_ports', fn (Blueprint $t) => $t->dropColumn('color_cola'));
        }
    }
};
