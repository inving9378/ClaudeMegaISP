<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2199 — vínculo componente ↔ item de la Hoja de Ruta. Solo el vínculo: el estado del item se lee
 * siempre de roadmap_items, nunca se copia. Aditiva (no altera roadmap_items).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_component_items')) {
            return;
        }
        Schema::create('devctl_component_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('component_id')->constrained('devctl_components')->cascadeOnDelete();
            $t->foreignId('roadmap_item_id')->constrained('roadmap_items')->cascadeOnDelete();
            $t->string('estado', 20)->default('sugerido');      // sugerido | confirmado | rechazado
            $t->unsignedBigInteger('revisado_por_id')->nullable();
            $t->timestamp('revisado_at')->nullable();
            $t->timestamps();
            $t->unique(['component_id', 'roadmap_item_id'], 'devctl_comp_item_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_component_items');
    }
};
