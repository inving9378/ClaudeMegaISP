<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2205 (Control de desarrollo, Fase 3.c) — dependencias entre componentes. Aditiva.
 * No tiene relación con roadmap_items.depende_de (dependencia entre tareas).
 * Descartar es un estado, nunca borrar: así el análisis estático no vuelve a sugerirla.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_dependencies')) {
            return;
        }
        Schema::create('devctl_dependencies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();   // el que depende
            $t->foreignId('depende_de_id')->constrained('devctl_components')->restrictOnDelete();  // lo que necesita
            $t->string('tipo', 20);
            $t->string('exigencia', 20)->default('sin_informacion');
            $t->string('estado', 20)->default('por_confirmar')->index();
            $t->string('situacion', 20)->default('sin_informacion');
            $t->string('confianza', 20)->default('sin_informacion');
            $t->string('origen', 20);                                                              // persona | analisis_estatico
            $t->text('evidencia')->nullable();
            $t->unsignedBigInteger('revisado_por_id')->nullable();
            $t->timestamp('revisado_at')->nullable();
            $t->timestamps();
            $t->unique(['component_id', 'depende_de_id', 'tipo'], 'devctl_dependencies_unica');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_dependencies');
    }
};
