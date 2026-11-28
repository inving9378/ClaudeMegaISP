<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2201 — funcionalidades de un componente: sobre las comprometidas se mide el avance funcional. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_features')) {
            return;
        }
        Schema::create('devctl_features', function (Blueprint $t) {
            $t->id();
            $t->foreignId('component_id')->constrained('devctl_components')->cascadeOnDelete();
            $t->string('nombre', 190);
            $t->text('descripcion')->nullable();
            $t->boolean('comprometida')->default(false);
            $t->string('estado', 20)->default('sin_informacion');
            $t->unsignedBigInteger('creada_por_id')->nullable();
            $t->timestamps();
            $t->index(['component_id', 'comprometida']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_features');
    }
};
