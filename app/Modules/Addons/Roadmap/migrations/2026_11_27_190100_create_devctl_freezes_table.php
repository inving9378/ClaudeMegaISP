<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2207 — congelamientos, límites de trabajo en curso y excepciones aprobadas. Son AVISOS: el
 * despachador no lee esta tabla. No se borran: se levantan. Aditiva.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_freezes')) {
            return;
        }
        Schema::create('devctl_freezes', function (Blueprint $t) {
            $t->id();
            $t->string('clase', 20);                                   // congelamiento | limite | excepcion
            $t->foreignId('freeze_id')->nullable()->constrained('devctl_freezes')->restrictOnDelete();
            $t->foreignId('component_id')->nullable()->constrained('devctl_components')->restrictOnDelete();
            $t->string('area', 120)->nullable();                       // slug `area-*` de la Hoja de ruta
            $t->unsignedSmallInteger('limite_en_curso')->nullable();
            $t->unsignedBigInteger('roadmap_item_id')->nullable();     // tarea exceptuada
            $t->text('motivo');
            $t->date('hasta')->nullable();                             // null = hasta que se levante
            $t->unsignedBigInteger('aprobada_por_id');
            $t->string('aprobada_por_login', 190);
            $t->timestamp('levantada_at')->nullable();
            $t->unsignedBigInteger('levantada_por_id')->nullable();
            $t->text('levantada_motivo')->nullable();
            $t->timestamps();
            $t->index(['clase', 'levantada_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_freezes');
    }
};
