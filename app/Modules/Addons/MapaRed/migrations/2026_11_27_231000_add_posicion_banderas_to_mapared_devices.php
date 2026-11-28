<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2231 — posición del splitter en la vista «Banderas» de la caja: desplazamiento en px desde su lugar de siempre
 * (nulo = sin mover). `position_x/y` siguen siendo las del lienzo «Equipos y puertos». Solo aditiva.
 */
return new class extends Migration
{
    private const COLUMNAS = ['banderas_dx', 'banderas_dy'];

    public function up(): void
    {
        foreach (self::COLUMNAS as $columna) {
            if (! Schema::hasColumn('mapared_devices', $columna)) {
                Schema::table('mapared_devices', fn (Blueprint $t) => $t->smallInteger($columna)->nullable()->after('position_y'));
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $columna) {
            if (Schema::hasColumn('mapared_devices', $columna)) {
                Schema::table('mapared_devices', fn (Blueprint $t) => $t->dropColumn($columna));
            }
        }
    }
};
