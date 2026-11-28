<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1498 (M-S9 F4a, parte de #1456) — datos del latiguillo en mapared_devices_ports_connections.
 * Aditiva: solo columnas nullable (`color` ya existía y no se toca). Las conexiones existentes no cambian.
 */
return new class extends Migration
{
    private const TABLA = 'mapared_devices_ports_connections';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLA)) {
            return;
        }
        Schema::table(self::TABLA, function (Blueprint $table) {
            if (! Schema::hasColumn(self::TABLA, 'largo_calculado_m')) {
                $table->decimal('largo_calculado_m', 8, 2)->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'holgura_m')) {
                $table->decimal('holgura_m', 8, 2)->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'largo_manual_m')) {
                $table->decimal('largo_manual_m', 8, 2)->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'conector_a')) {
                $table->string('conector_a', 10)->nullable(); // SC/APC, SC/UPC, LC/APC, LC/UPC
            }
            if (! Schema::hasColumn(self::TABLA, 'conector_b')) {
                $table->string('conector_b', 10)->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'etiqueta')) {
                $table->string('etiqueta', 120)->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'nota')) {
                $table->text('nota')->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'estado')) {
                $table->string('estado', 20)->nullable(); // planeado / instalado
            }
            if (! Schema::hasColumn(self::TABLA, 'instalado_por')) {
                $table->unsignedBigInteger('instalado_por')->nullable();
            }
            if (! Schema::hasColumn(self::TABLA, 'instalado_at')) {
                $table->timestamp('instalado_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLA)) {
            return;
        }
        $cols = array_values(array_filter([
            'largo_calculado_m', 'holgura_m', 'largo_manual_m', 'conector_a', 'conector_b',
            'etiqueta', 'nota', 'estado', 'instalado_por', 'instalado_at',
        ], fn ($c) => Schema::hasColumn(self::TABLA, $c)));
        if ($cols) {
            Schema::table(self::TABLA, fn (Blueprint $table) => $table->dropColumn($cols));
        }
    }
};
