<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Garantía del trabajo del técnico (18-nov-2026, plática Irving–David): la garantía que se le asigna
 * al técnico que hizo el trabajo en los últimos 6 meses queda ligada a esa orden. Sirve para no darle
 * bono de potencia y para el tablero de garantías. Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tasks', 'garantia_de_tarea_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->unsignedBigInteger('garantia_de_tarea_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tasks', 'garantia_de_tarea_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropIndex(['garantia_de_tarea_id']);
                $table->dropColumn('garantia_de_tarea_id');
            });
        }
    }
};
