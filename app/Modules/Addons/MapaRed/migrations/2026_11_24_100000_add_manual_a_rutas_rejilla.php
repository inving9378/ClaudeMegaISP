<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1987 (rejillas 3/3) — ruta de cable editada a mano. Solo aditiva:
 *  - `manual`: la ruta fue ajustada arrastrando dobleces; el recálculo por cambio de rejillas la conserva.
 *  - `tramos_fuera`: cuántos tramos quedan fuera de toda rejilla (se pintan en rojo punteado).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_rutas_rejilla')) {
            return;
        }
        Schema::table('mapared_rutas_rejilla', function (Blueprint $t) {
            if (! Schema::hasColumn('mapared_rutas_rejilla', 'manual')) {
                $t->boolean('manual')->default(false);
            }
            if (! Schema::hasColumn('mapared_rutas_rejilla', 'tramos_fuera')) {
                $t->unsignedSmallInteger('tramos_fuera')->default(0);
            }
        });
    }

    public function down(): void
    {
        foreach (['manual', 'tramos_fuera'] as $c) {
            if (Schema::hasTable('mapared_rutas_rejilla') && Schema::hasColumn('mapared_rutas_rejilla', $c)) {
                Schema::table('mapared_rutas_rejilla', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
