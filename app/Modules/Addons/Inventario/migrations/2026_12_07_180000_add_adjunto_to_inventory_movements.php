<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2605 — «Factura o nota» de Registrar ingreso: un archivo (PDF, JPG o PNG) por ingreso, en disco privado.
 * Solo agrega columnas nulas a los movimientos; no toca los ingresos existentes. down() quita solo estas.
 */
return new class extends Migration
{
    private const COLUMNAS = ['adjunto_path', 'adjunto_nombre', 'adjunto_mime', 'adjunto_tamano'];

    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $t) {
            if (! Schema::hasColumn('inventory_movements', 'adjunto_path')) {
                $t->string('adjunto_path', 255)->nullable();
            }
            if (! Schema::hasColumn('inventory_movements', 'adjunto_nombre')) {
                $t->string('adjunto_nombre', 255)->nullable();
            }
            if (! Schema::hasColumn('inventory_movements', 'adjunto_mime')) {
                $t->string('adjunto_mime', 100)->nullable();
            }
            if (! Schema::hasColumn('inventory_movements', 'adjunto_tamano')) {
                $t->unsignedInteger('adjunto_tamano')->nullable();
            }
        });
    }

    public function down(): void
    {
        $existentes = array_values(array_filter(self::COLUMNAS, fn ($c) => Schema::hasColumn('inventory_movements', $c)));
        if ($existentes) {
            Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropColumn($existentes));
        }
    }
};
