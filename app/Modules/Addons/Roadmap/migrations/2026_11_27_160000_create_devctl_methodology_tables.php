<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2201 (Control de desarrollo, Fase 2.a) — metodología versionada: cada versión trae sus propias
 * dimensiones y criterios, que no se editan (cambiar = versión nueva). Aditiva.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('devctl_methodologies')) {
            Schema::create('devctl_methodologies', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('version')->unique();
                $t->string('nombre', 190);
                $t->text('notas')->nullable();
                $t->string('estado', 20)->default('borrador')->index();
                $t->json('niveles')->nullable();                    // M0–M5: nivel, nombre, descripcion, umbral
                $t->timestamp('niveles_aprobados_at')->nullable();  // sin fecha, los niveles no se muestran
                $t->unsignedBigInteger('niveles_aprobados_por_id')->nullable();
                $t->timestamp('activada_at')->nullable();
                $t->unsignedBigInteger('creada_por_id')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('devctl_dimensions')) {
            Schema::create('devctl_dimensions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('methodology_id')->constrained('devctl_methodologies')->cascadeOnDelete();
                $t->string('clave', 60);
                $t->string('nombre', 190);
                $t->decimal('peso', 6, 2);
                $t->unsignedSmallInteger('orden')->default(0);
                $t->timestamps();
                $t->unique(['methodology_id', 'clave']);
            });
        }

        if (! Schema::hasTable('devctl_criteria')) {
            Schema::create('devctl_criteria', function (Blueprint $t) {
                $t->id();
                $t->foreignId('methodology_id')->constrained('devctl_methodologies')->cascadeOnDelete();
                $t->foreignId('dimension_id')->constrained('devctl_dimensions')->cascadeOnDelete();
                $t->string('clave', 80);                            // estable entre versiones
                $t->string('nombre', 190);
                $t->text('descripcion')->nullable();
                $t->decimal('peso', 6, 2)->default(1);
                $t->json('tipos_componente')->nullable();           // null = todos los tipos
                $t->string('nivel_obligatorio', 4)->nullable();     // M0–M5
                $t->boolean('bloqueante')->default(false);
                $t->boolean('para_produccion')->default(false);
                $t->boolean('para_comercializacion')->default(false);
                $t->boolean('en_definicion_terminado')->default(false);
                $t->unsignedSmallInteger('orden')->default(0);
                $t->timestamps();
                $t->unique(['methodology_id', 'clave']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_criteria');
        Schema::dropIfExists('devctl_dimensions');
        Schema::dropIfExists('devctl_methodologies');
    }
};
