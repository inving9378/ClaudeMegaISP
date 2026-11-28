<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1200, Fase E1 — catálogo de áreas de trabajo (planta externa y las que vengan), cada una
 * con su supervisor (un colaborador).
 *
 * - Siembra solo el área genérica «Planta externa», sin supervisor: no se siembran personas.
 * - Nunca se borra un área: se desactiva con active=0.
 *
 * Aditiva e idempotente; down() quita solo lo que crea.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_areas')) {
            Schema::create('talento_areas', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 100)->unique('tarea_nombre_unique');
                $table->unsignedBigInteger('supervisor_colaborador_id')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('supervisor_colaborador_id', 'tarea_supervisor_fk')
                    ->references('id')->on('talento_colaboradores')
                    ->nullOnDelete();
            });
        }

        if (! DB::table('talento_areas')->where('nombre', 'Planta externa')->exists()) {
            DB::table('talento_areas')->insert([
                'nombre' => 'Planta externa', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_areas');
    }
};
