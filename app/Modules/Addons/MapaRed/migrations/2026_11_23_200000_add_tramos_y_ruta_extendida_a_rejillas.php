<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1985 (rejillas 1/3) — modelo de rejilla dibujable y ruta de cable por rejilla. Solo aditiva:
 * la geometría vieja (`puntos`, `ancho_px`) se conserva como dato.
 *  - mapared_rejillas: `tramos` (lista de tramos {a,b}, siempre horizontales o verticales) y `ancho_cm`.
 *  - mapared_rutas_rejilla: puntos de entrada y salida de rejilla, cm sueltos, largo en cm, `pendiente`,
 *    `aviso` y los racks (rectángulos) de origen y destino para poder recalcular.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_rejillas')) {
            Schema::table('mapared_rejillas', function (Blueprint $t) {
                if (! Schema::hasColumn('mapared_rejillas', 'tramos')) {
                    $t->json('tramos')->nullable();
                }
                if (! Schema::hasColumn('mapared_rejillas', 'ancho_cm')) {
                    $t->unsignedSmallInteger('ancho_cm')->default(12);
                }
            });
        }
        if (Schema::hasTable('mapared_rutas_rejilla')) {
            Schema::table('mapared_rutas_rejilla', function (Blueprint $t) {
                foreach (['punto_entrada', 'punto_salida', 'desde_rack', 'hasta_rack'] as $c) {
                    if (! Schema::hasColumn('mapared_rutas_rejilla', $c)) {
                        $t->json($c)->nullable();
                    }
                }
                foreach (['largo_cm', 'suelto_ini_cm', 'suelto_fin_cm'] as $c) {
                    if (! Schema::hasColumn('mapared_rutas_rejilla', $c)) {
                        $t->unsignedInteger($c)->default(0);
                    }
                }
                if (! Schema::hasColumn('mapared_rutas_rejilla', 'pendiente')) {
                    $t->boolean('pendiente')->default(false);
                }
                if (! Schema::hasColumn('mapared_rutas_rejilla', 'aviso')) {
                    $t->string('aviso', 200)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['mapared_rejillas' => ['tramos', 'ancho_cm'],
            'mapared_rutas_rejilla' => ['punto_entrada', 'punto_salida', 'desde_rack', 'hasta_rack', 'largo_cm', 'suelto_ini_cm', 'suelto_fin_cm', 'pendiente', 'aviso']] as $tabla => $cols) {
            foreach ($cols as $c) {
                if (Schema::hasColumn($tabla, $c)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
