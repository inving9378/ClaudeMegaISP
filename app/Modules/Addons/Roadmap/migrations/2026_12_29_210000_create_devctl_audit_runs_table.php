<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3463 (Fase 5.a de #2198) — una fila por corrida de auditoría de Control de desarrollo:
 * qué alcance, sobre qué commit, con qué herramienta, quién la corrió y cómo terminó.
 * Aditiva: solo crea la tabla. Los hallazgos viven en `devctl_findings`; aquí solo el conteo.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_audit_runs')) {
            return;
        }
        Schema::create('devctl_audit_runs', function (Blueprint $t) {
            $t->id();
            $t->string('alcance', 190);                              // componente, módulo o «todo»
            $t->string('commit', 64)->nullable();
            $t->string('herramienta', 120);
            $t->string('responsable', 190)->nullable();              // login o sesión que la lanzó
            $t->string('estado', 20)->default('pendiente');          // pendiente|en_curso|completada|fallida|cancelada
            $t->timestamp('inicio_at')->nullable();
            $t->timestamp('fin_at')->nullable();
            $t->unsignedInteger('duracion_seg')->nullable();
            $t->text('limitaciones')->nullable();                    // qué no pudo revisar
            $t->unsignedSmallInteger('intentos')->default(1);
            $t->text('error')->nullable();
            $t->unsignedInteger('hallazgos_confirmados')->default(0);
            $t->unsignedInteger('hallazgos_sospechas')->default(0);
            $t->timestamps();
            $t->index(['estado', 'inicio_at']);
            $t->index('alcance');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_audit_runs');
    }
};
