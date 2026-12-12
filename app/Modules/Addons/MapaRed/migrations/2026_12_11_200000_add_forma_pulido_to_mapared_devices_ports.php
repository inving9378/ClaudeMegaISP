<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2829 (F1a de #2825/#2824) — SFP activos: forma y pulido del conector por puerto de equipo activo.
 * `transceiver` ya existe (2026_11_13_100000); aquí solo se guardan sus valores nuevos (vacio|dual|simple).
 * NULL = legacy = simple, LC/SC según equipo, APC. Sin backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_devices_ports', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_devices_ports', 'transceiver')) {
                $table->string('transceiver')->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'conector_forma')) {
                $table->string('conector_forma', 4)->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'pulido')) {
                $table->string('pulido', 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_devices_ports', function (Blueprint $table) {
            foreach (['pulido', 'conector_forma'] as $c) {
                if (Schema::hasColumn('mapared_devices_ports', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
