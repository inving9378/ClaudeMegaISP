<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2207 — hallazgos (registro manual) y deuda técnica. La tarea se referencia por id; su estado se
 * lee de roadmap_items, no se copia. La huella impide registrar dos veces lo mismo. Aditiva.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (['devctl_findings', 'devctl_debts'] as $tabla) {
            if (Schema::hasTable($tabla)) {
                continue;
            }
            Schema::create($tabla, function (Blueprint $t) use ($tabla) {
                $t->id();
                $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();
                if ($tabla === 'devctl_debts') {
                    $t->foreignId('finding_id')->nullable()->constrained('devctl_findings')->restrictOnDelete();
                }
                $t->string('titulo', 190);
                $t->text('detalle');
                $t->string('severidad', 20)->default('sin_informacion');
                $t->char('huella', 64);
                $t->string('estado', 20)->default('abierto');          // abierto | resuelto | descartado
                $t->boolean('bloqueo')->default(false);
                $t->text('bloqueo_motivo')->nullable();
                $t->string('propuesta_accion', 20)->nullable();        // crear | vincular
                $t->string('propuesta_titulo', 190)->nullable();
                $t->char('propuesta_nivel', 1)->nullable();
                $t->unsignedBigInteger('propuesta_item_id')->nullable();
                $t->unsignedBigInteger('propuesta_por_id')->nullable();
                $t->timestamp('propuesta_at')->nullable();
                $t->unsignedBigInteger('roadmap_item_id')->nullable()->index();
                $t->string('tarea_origen', 20)->nullable();            // creada | vinculada
                $t->unsignedBigInteger('aprobada_por_id')->nullable();
                $t->timestamp('aprobada_at')->nullable();
                $t->text('resolucion')->nullable();
                $t->foreignId('evidence_id')->nullable()->constrained('devctl_evidences')->restrictOnDelete();
                $t->unsignedBigInteger('cerrado_por_id')->nullable();
                $t->timestamp('cerrado_at')->nullable();
                $t->unsignedBigInteger('registrado_por_id');
                $t->timestamps();
                $t->unique(['component_id', 'huella']);
                $t->index(['estado', 'propuesta_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_debts');
        Schema::dropIfExists('devctl_findings');
    }
};
