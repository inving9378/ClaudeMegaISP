<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2201 — evaluaciones append-only: la vigente es la última de cada componente y criterio. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_assessments')) {
            return;
        }
        Schema::create('devctl_assessments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();
            $t->foreignId('methodology_id')->constrained('devctl_methodologies')->restrictOnDelete();
            $t->foreignId('criterion_id')->constrained('devctl_criteria')->restrictOnDelete();
            $t->string('criterio_clave', 80);
            $t->char('criterio_huella', 40);          // texto del criterio evaluado
            $t->string('resultado', 20);
            $t->text('justificacion')->nullable();
            $t->unsignedBigInteger('evaluado_por_id'); // siempre una persona
            $t->timestamp('created_at')->nullable();
            $t->index(['component_id', 'criterio_clave', 'id'], 'devctl_assessments_vigente_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_assessments');
    }
};
