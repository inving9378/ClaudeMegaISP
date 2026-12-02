<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2-dic-2026 (jefe de planta externa): el tiempo de trayecto de un punto a otro. Empieza al tocar «Comenzar trayecto»
 * (al cerrar una orden o desde «Hoy») y termina solo al iniciar la siguiente orden o al terminar el día. Guarda de qué
 * orden a qué orden fue y dónde empezó y terminó. Solo agrega una tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_trayectos')) {
            return;
        }
        Schema::create('talento_trayectos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('colaborador_id')->nullable();
            $t->unsignedBigInteger('desde_tarea_id')->nullable(); // la orden que acababa de cerrar
            $t->unsignedBigInteger('hasta_tarea_id')->nullable(); // la orden que inició al llegar
            $t->dateTime('inicio_at');
            $t->dateTime('fin_at')->nullable();
            $t->string('fin_motivo', 20)->nullable();             // orden | dia | manual
            $t->decimal('inicio_lat', 10, 7)->nullable();
            $t->decimal('inicio_lng', 10, 7)->nullable();
            $t->decimal('fin_lat', 10, 7)->nullable();
            $t->decimal('fin_lng', 10, 7)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'fin_at']);
            $t->index('inicio_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_trayectos');
    }
};
