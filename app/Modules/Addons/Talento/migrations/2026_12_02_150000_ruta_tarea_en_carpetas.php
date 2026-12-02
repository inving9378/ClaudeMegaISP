<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2-dic-2026 (jefe de planta externa): «que la ruta se genere como orden de trabajo». La carpeta guarda la orden que
 * salió de su ruta dibujada (un tendido o tramo de fibra), para mostrarla con la carpeta y para que quien la recibe vea
 * la ruta en su mapa. Solo agrega una columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_recorridos') && ! Schema::hasColumn('talento_recorridos', 'ruta_tarea_id')) {
            Schema::table('talento_recorridos', function (Blueprint $t) {
                $t->unsignedBigInteger('ruta_tarea_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_recorridos', 'ruta_tarea_id')) {
            Schema::table('talento_recorridos', function (Blueprint $t) {
                $t->dropIndex(['ruta_tarea_id']);
                $t->dropColumn('ruta_tarea_id');
            });
        }
    }
};
