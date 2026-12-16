<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2892 (F2 de #2890) — Diseñador de puertos: posición guardada por puerto de equipo.
 * `fila`/`columna` (desde 1), `etiqueta` (lo impreso en el equipo; no cambia el id) y `tipo_puerto`
 * (sfp|cobre|consola). Todo NULL = «calcular con la disposición actual» (ver MapaRedDevicePort::posicion*).
 * Solo aditiva, sin backfill.
 */
return new class extends Migration
{
    private const COLUMNAS = ['fila', 'columna', 'etiqueta', 'tipo_puerto'];

    public function up(): void
    {
        Schema::table('mapared_devices_ports', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_devices_ports', 'fila')) {
                $table->unsignedSmallInteger('fila')->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'columna')) {
                $table->unsignedSmallInteger('columna')->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'etiqueta')) {
                $table->string('etiqueta', 60)->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'tipo_puerto')) {
                $table->string('tipo_puerto', 10)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_devices_ports', function (Blueprint $table) {
            foreach (self::COLUMNAS as $c) {
                if (Schema::hasColumn('mapared_devices_ports', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
