<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1983 — las entradas del site solo pueden estar a la izquierda o a la derecha. Aditiva: agrega `lado_anterior`
 * (nula), guarda ahí el lado viejo de las entradas arriba/abajo y las pasa a izquierda. `down()` les devuelve su lado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_site_entradas', 'lado_anterior')) {
            Schema::table('mapared_site_entradas', function (Blueprint $table) {
                $table->string('lado_anterior', 10)->nullable()->after('lado');
            });
        }
        DB::table('mapared_site_entradas')->whereIn('lado', ['arriba', 'abajo'])->update([
            'lado_anterior' => DB::raw('lado'), 'lado' => 'izquierda',
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_site_entradas', 'lado_anterior')) {
            DB::table('mapared_site_entradas')->whereNotNull('lado_anterior')->update(['lado' => DB::raw('lado_anterior')]);
            Schema::table('mapared_site_entradas', function (Blueprint $table) {
                $table->dropColumn('lado_anterior');
            });
        }
    }
};
