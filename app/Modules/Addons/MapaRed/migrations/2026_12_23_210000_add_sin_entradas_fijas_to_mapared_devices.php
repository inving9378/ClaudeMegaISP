<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #3311 — las entradas fijas (#3277) van solo en charolas NUEVAS. La columna se crea con valor 1, así lo que ya existe
 * queda marcado «sin entradas fijas», y después el valor por defecto pasa a 0 para todo lo que se cree de aquí en adelante.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_devices', 'sin_entradas_fijas')) {
            Schema::table('mapared_devices', function (Blueprint $t) {
                $t->boolean('sin_entradas_fijas')->default(true);
            });
        }
        DB::statement('ALTER TABLE mapared_devices ALTER COLUMN sin_entradas_fijas SET DEFAULT 0');
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_devices', 'sin_entradas_fijas')) {
            Schema::table('mapared_devices', fn (Blueprint $t) => $t->dropColumn('sin_entradas_fijas'));
        }
    }
};
