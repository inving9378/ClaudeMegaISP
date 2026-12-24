<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3073 — cada captura «antes/después» guarda su resumen (salida del splitter, esperada, diferencia y semáforo)
 * para mostrarla como tarjeta en Evidencias. Solo aditiva (columnas nullable); down() las quita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_potencia_capturas', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_potencia_capturas', 'salida_dbm')) {
                $table->decimal('salida_dbm', 6, 2)->nullable();
            }
            if (! Schema::hasColumn('mapared_potencia_capturas', 'esperada_dbm')) {
                $table->decimal('esperada_dbm', 6, 2)->nullable();
            }
            if (! Schema::hasColumn('mapared_potencia_capturas', 'diferencia_db')) {
                $table->decimal('diferencia_db', 6, 2)->nullable();
            }
            if (! Schema::hasColumn('mapared_potencia_capturas', 'semaforo')) {
                $table->string('semaforo', 10)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_potencia_capturas', function (Blueprint $table) {
            foreach (['salida_dbm', 'esperada_dbm', 'diferencia_db', 'semaforo'] as $c) {
                if (Schema::hasColumn('mapared_potencia_capturas', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
