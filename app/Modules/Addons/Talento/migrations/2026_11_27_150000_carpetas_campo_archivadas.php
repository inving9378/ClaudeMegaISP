<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carpetas de campo archivadas (27-nov-2026, pedido del jefe de planta externa): «no me gustaría eliminarla completa
 * porque después cómo tengo esas evidencias; mejor que quede inactiva pero en el historial». Una carpeta archivada sale
 * de «Mis carpetas» y del mapa, y se ve en «Archivadas» con sus pines y órdenes; se puede sacar del archivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talento_recorridos', function (Blueprint $table) {
            if (! Schema::hasColumn('talento_recorridos', 'archivada_at')) {
                $table->timestamp('archivada_at')->nullable()->after('evaluado_por');
            }
            if (! Schema::hasColumn('talento_recorridos', 'archivada_por')) {
                $table->unsignedBigInteger('archivada_por')->nullable()->after('archivada_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('talento_recorridos', function (Blueprint $table) {
            foreach (['archivada_por', 'archivada_at'] as $columna) {
                if (Schema::hasColumn('talento_recorridos', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
    }
};
