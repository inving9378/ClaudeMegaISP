<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2615 (c) — «Corregir» un movimiento: el movimiento de corrección apunta al que corrige y guarda el motivo;
 * el original guarda cuál lo corrigió (ya no se corrige otra vez). Solo columnas nulas: lo existente queda vacío,
 * sin backfill. down() quita solo estas.
 */
return new class extends Migration
{
    private const COLUMNAS = ['corrige_movimiento_id', 'corregido_por_movimiento_id', 'motivo_correccion'];

    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $t) {
            if (! Schema::hasColumn('inventory_movements', 'corrige_movimiento_id')) {
                $t->unsignedBigInteger('corrige_movimiento_id')->nullable()->index();
            }
            if (! Schema::hasColumn('inventory_movements', 'corregido_por_movimiento_id')) {
                $t->unsignedBigInteger('corregido_por_movimiento_id')->nullable();
            }
            if (! Schema::hasColumn('inventory_movements', 'motivo_correccion')) {
                $t->string('motivo_correccion', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventory_movements', 'corrige_movimiento_id')) {
            Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropIndex(['corrige_movimiento_id']));
        }
        $existentes = array_values(array_filter(self::COLUMNAS, fn ($c) => Schema::hasColumn('inventory_movements', $c)));
        if ($existentes) {
            Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropColumn($existentes));
        }
    }
};
