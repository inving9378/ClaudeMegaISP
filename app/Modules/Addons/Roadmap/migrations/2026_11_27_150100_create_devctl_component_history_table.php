<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2199 — historial append-only de los componentes. Aditiva. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_component_history')) {
            return;
        }
        Schema::create('devctl_component_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();
            $t->string('evento', 30);
            $t->json('cambios')->nullable();                    // {campo: [antes, después]}
            $t->string('origen', 20);                           // descubrimiento | persona
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_component_history');
    }
};
