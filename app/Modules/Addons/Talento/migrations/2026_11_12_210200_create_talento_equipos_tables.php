<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1200, Fase E2 — equipos fijos de un área y sus integrantes.
 *
 * - talento_equipos: área, nombre (único dentro del área), activo. Nunca se borra: se desactiva.
 * - talento_equipo_miembros: historial de membresías. Quitar a alguien NO borra la fila: le pone
 *   fecha de salida (`hasta`) y quién lo quitó.
 * - Un colaborador está en UN solo equipo a la vez: la columna generada `colaborador_abierto` vale el
 *   colaborador mientras la membresía está abierta (hasta NULL) y NULL al cerrarse; su índice único
 *   lo garantiza en la base. Desactivar un equipo cierra sus membresías, así que «una membresía
 *   abierta» equivale a «un equipo activo».
 *
 * Aditiva e idempotente; down() quita solo lo que crea.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_equipos')) {
            Schema::create('talento_equipos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('talento_area_id');
                $table->string('nombre', 100);
                $table->boolean('active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['talento_area_id', 'nombre'], 'tequipo_area_nombre_unique');
                $table->foreign('talento_area_id', 'tequipo_area_fk')
                    ->references('id')->on('talento_areas')
                    ->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('talento_equipo_miembros')) {
            Schema::create('talento_equipo_miembros', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('talento_equipo_id');
                $table->unsignedBigInteger('talento_colaborador_id');
                $table->dateTime('desde');
                $table->dateTime('hasta')->nullable();
                $table->unsignedBigInteger('agregado_por')->nullable();
                $table->unsignedBigInteger('quitado_por')->nullable();
                $table->unsignedBigInteger('colaborador_abierto')->nullable()
                    ->storedAs('IF(`hasta` IS NULL, `talento_colaborador_id`, NULL)');
                $table->timestamps();

                $table->unique('colaborador_abierto', 'temiembro_un_equipo_a_la_vez');
                $table->index(['talento_equipo_id', 'hasta'], 'temiembro_equipo_hasta_idx');
                $table->foreign('talento_equipo_id', 'temiembro_equipo_fk')
                    ->references('id')->on('talento_equipos')
                    ->restrictOnDelete();
                $table->foreign('talento_colaborador_id', 'temiembro_colaborador_fk')
                    ->references('id')->on('talento_colaboradores')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_equipo_miembros');
        Schema::dropIfExists('talento_equipos');
    }
};
