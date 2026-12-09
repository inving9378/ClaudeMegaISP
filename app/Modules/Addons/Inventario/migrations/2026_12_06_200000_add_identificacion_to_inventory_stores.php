<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2536 (E2 de #2516) — datos de identificación del almacén para el alta en tres pasos:
 * código corto, tipo, teléfono y dirección. Solo agrega columnas nulas; down() quita solo estas.
 */
return new class extends Migration
{
    private const COLUMNAS = ['codigo', 'tipo', 'telefono', 'direccion'];

    public function up(): void
    {
        Schema::table('inventory_stores', function (Blueprint $t) {
            if (! Schema::hasColumn('inventory_stores', 'codigo')) {
                $t->string('codigo', 20)->nullable()->after('name');
            }
            if (! Schema::hasColumn('inventory_stores', 'tipo')) {
                $t->string('tipo', 30)->nullable()->after('codigo');
            }
            if (! Schema::hasColumn('inventory_stores', 'telefono')) {
                $t->string('telefono', 30)->nullable()->after('tipo');
            }
            if (! Schema::hasColumn('inventory_stores', 'direccion')) {
                $t->string('direccion', 255)->nullable()->after('telefono');
            }
        });
    }

    public function down(): void
    {
        $existentes = array_values(array_filter(self::COLUMNAS, fn ($c) => Schema::hasColumn('inventory_stores', $c)));
        if ($existentes) {
            Schema::table('inventory_stores', fn (Blueprint $t) => $t->dropColumn($existentes));
        }
    }
};
