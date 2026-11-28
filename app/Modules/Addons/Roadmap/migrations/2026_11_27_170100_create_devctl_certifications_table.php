<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2202 — certificaciones por versión. No se borran: pasan a «pendiente de revalidación». Aditiva. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_certifications')) {
            return;
        }
        Schema::create('devctl_certifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();
            $t->foreignId('methodology_id')->constrained('devctl_methodologies')->restrictOnDelete();
            $t->string('version', 60);
            $t->string('commit', 40)->nullable();
            $t->string('estado', 30)->default('vigente');
            $t->text('nota');
            $t->json('resumen');                              // lo que se aprobó, tal como estaba
            $t->unsignedBigInteger('certificada_por_id');     // siempre una persona con sesión web
            $t->string('certificada_por_login', 190);
            $t->string('ip', 45)->nullable();
            $t->timestamp('certificada_at');
            $t->string('revalidacion_motivo', 30)->nullable();
            $t->text('revalidacion_detalle')->nullable();
            $t->unsignedBigInteger('revalidacion_por_id')->nullable();
            $t->timestamp('revalidacion_at')->nullable();
            $t->timestamps();
            $t->index(['component_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_certifications');
    }
};
