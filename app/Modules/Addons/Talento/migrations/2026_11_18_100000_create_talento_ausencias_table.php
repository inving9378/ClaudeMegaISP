<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ausencias justificadas (18-nov-2026, F2 de la regla por puesto): un día laboral sin marca de asistencia
 * no siempre es falta; puede ser vacaciones, permiso o incapacidad. Se registran por rango de fechas.
 *  - con_goce = false descuenta esos días del sueldo base (como una falta);
 *  - colaborador_id null + tipo no_laborable = día no laborable de la empresa (feriado), para todos.
 * Un día justificado no quita los bonos de asistencia ni de puntualidad. Ver AsistenciaSemanaService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_ausencias')) {
            return;
        }
        Schema::create('talento_ausencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colaborador_id')->nullable()->constrained('talento_colaboradores')->cascadeOnDelete();
            $table->enum('tipo', ['vacaciones', 'permiso', 'incapacidad', 'no_laborable']);
            $table->date('desde');
            $table->date('hasta');
            $table->boolean('con_goce')->default(true);
            $table->string('notas', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['colaborador_id', 'desde', 'hasta'], 'talento_ausencias_colab_rango_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_ausencias');
    }
};
