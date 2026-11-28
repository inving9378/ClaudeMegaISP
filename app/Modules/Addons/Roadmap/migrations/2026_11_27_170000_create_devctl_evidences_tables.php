<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2202 (Control de desarrollo, Fase 2.b) — evidencias de un componente (append-only), su liga con
 * las evaluaciones y la versión que hoy se está demostrando. Aditiva.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('devctl_components', 'version_actual')) {
            Schema::table('devctl_components', function (Blueprint $t) {
                $t->string('version_actual', 60)->nullable(); // null = desconocida; la declara una persona
            });
        }

        if (! Schema::hasTable('devctl_evidences')) {
            Schema::create('devctl_evidences', function (Blueprint $t) {
                $t->id();
                $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();
                $t->string('tipo', 30);
                $t->date('fecha');                          // cuándo se obtuvo
                $t->string('origen', 190);                  // de dónde sale
                $t->text('alcance');                        // qué demuestra y qué no
                $t->string('referencia', 500)->nullable();
                $t->string('version', 60);
                $t->string('commit', 40)->nullable();
                $t->date('vigente_hasta');
                $t->unsignedBigInteger('registrada_por_id');
                $t->timestamp('created_at')->nullable();
                $t->index(['component_id', 'id']);
            });
        }

        if (! Schema::hasTable('devctl_assessment_evidences')) {
            Schema::create('devctl_assessment_evidences', function (Blueprint $t) {
                $t->foreignId('assessment_id')->constrained('devctl_assessments')->restrictOnDelete();
                $t->foreignId('evidence_id')->constrained('devctl_evidences')->restrictOnDelete();
                $t->primary(['assessment_id', 'evidence_id'], 'devctl_assessment_evidences_pk');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_assessment_evidences');
        Schema::dropIfExists('devctl_evidences');
        if (Schema::hasColumn('devctl_components', 'version_actual')) {
            Schema::table('devctl_components', fn (Blueprint $t) => $t->dropColumn('version_actual'));
        }
    }
};
