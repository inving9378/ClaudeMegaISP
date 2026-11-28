<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resultado de asistencia y puntualidad de una semana de pago (18-nov-2026, F2). Se recalcula cada vez que
 * se calcula la liquidación de esa semana mientras no esté cerrada; los bonos van al ledger con referencia a
 * este renglón. El descuento por retardos espera a que un supervisor lo confirme (descuento_estado).
 * `detalle` guarda cómo quedó cada día laboral (trabajado, retardo, justificado, falta, sin justificar).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_asistencia_semanas')) {
            return;
        }
        Schema::create('talento_asistencia_semanas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('colaborador_id')->constrained('talento_colaboradores')->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('talento_weekly_rules')->nullOnDelete();
            $table->date('week_start');
            $table->date('week_end');
            $table->unsignedTinyInteger('dias_laborales')->default(0);
            $table->unsignedTinyInteger('trabajados')->default(0);
            $table->unsignedTinyInteger('justificados')->default(0);
            $table->unsignedTinyInteger('faltas')->default(0);
            $table->unsignedTinyInteger('sin_justificar')->default(0);
            $table->unsignedTinyInteger('retardos')->default(0);
            $table->decimal('bono_asistencia', 10, 2)->nullable();
            $table->decimal('bono_puntualidad', 10, 2)->nullable();
            $table->decimal('descuento_retardos', 10, 2)->nullable();
            $table->enum('descuento_estado', ['no_aplica', 'pendiente', 'aplicado', 'descartado'])->default('no_aplica');
            $table->foreignId('confirmado_por')->nullable()->constrained('talento_colaboradores')->nullOnDelete();
            $table->timestamp('confirmado_at')->nullable();
            $table->json('detalle')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();
            $table->unique(['colaborador_id', 'week_start'], 'talento_asistencia_semanas_colab_semana_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_asistencia_semanas');
    }
};
