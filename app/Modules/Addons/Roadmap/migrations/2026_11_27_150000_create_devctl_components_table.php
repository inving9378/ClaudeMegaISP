<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2199 (Control de desarrollo, Fase 1.a) — inventario de componentes. Aditiva.
 * Los catálogos de valores viven en el modelo (columnas string: ampliarlos no pide ALTER).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('devctl_components')) {
            return;
        }
        Schema::create('devctl_components', function (Blueprint $t) {
            $t->id();
            $t->string('clave', 120)->unique();                 // id estable (slug, dir:*, ext:*)
            $t->string('nombre', 190);
            $t->string('tipo', 30)->index();
            $t->foreignId('padre_id')->nullable()->constrained('devctl_components')->nullOnDelete();
            $t->string('area', 120)->nullable();
            $t->string('clasificacion', 20)->default('candidato')->index();
            $t->string('estado_desarrollo', 30)->default('sin_informacion');
            $t->string('estado_operativo', 30)->default('sin_informacion');
            $t->string('estado_auditoria', 30)->default('sin_informacion');
            $t->string('criticidad', 20)->default('sin_informacion');
            $t->unsignedBigInteger('responsable_tecnico_id')->nullable();
            $t->unsignedBigInteger('responsable_negocio_id')->nullable();
            $t->date('fecha_inicio')->nullable();
            $t->date('fecha_objetivo')->nullable();
            $t->json('entornos')->nullable();                   // null = sin información
            // Hechos técnicos que mantiene el descubrimiento (no son juicio de una persona)
            $t->string('origen', 20);
            $t->string('ruta', 190)->nullable()->index();
            $t->json('datos_descubiertos')->nullable();
            $t->timestamp('descubierto_at')->nullable();
            $t->timestamp('desaparecido_at')->nullable();
            // Con fecha = revisado por una persona: el descubrimiento ya no toca nombre ni tipo
            $t->timestamp('revisado_at')->nullable();
            $t->unsignedBigInteger('revisado_por_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_components');
    }
};
