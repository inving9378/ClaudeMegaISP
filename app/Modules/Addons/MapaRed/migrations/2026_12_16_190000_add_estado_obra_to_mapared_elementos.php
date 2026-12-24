<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3094 (F1 de #3084) — estado de obra por elemento del mapa (postes, cajas, rutas…) y por fusión de caja:
 * planeado, en_ejecucion, ejecutado, validado. Nulo = sin estado (no se infiere nada de lo existente).
 * Aditiva; no toca `classification` (project/network). El historial va en mapared_historial.
 */
return new class extends Migration
{
    private const TABLAS = ['mapared_layers', 'mapared_caja_empalmes'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasColumn($tabla, 'estado_obra')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->string('estado_obra', 20)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (Schema::hasColumn($tabla, 'estado_obra')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('estado_obra'));
            }
        }
    }
};
