<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calidad del trabajo calificada por el supervisor (18-nov-2026, F2c; decisión de David: de 1 a 5 al validar).
 *  - talento_calificaciones_trabajo: una calificación por orden, del responsable de la orden.
 *  - talento_weekly_rules.bono_calificacion / calificacion_minima: la regla de sueldo del puesto paga el bono
 *    de la semana si el promedio de sus órdenes calificadas llega al mínimo. Null = el puesto no lo usa.
 * Ver CalificacionTrabajoService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_calificaciones_trabajo')) {
            Schema::create('talento_calificaciones_trabajo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tarea_id')->unique();
                $table->foreignId('colaborador_id')->constrained('talento_colaboradores')->cascadeOnDelete();
                $table->unsignedTinyInteger('calificacion');
                $table->unsignedBigInteger('calificado_por')->nullable();
                $table->timestamps();
                $table->index(['colaborador_id', 'created_at'], 'talento_calif_trabajo_colab_idx');
            });
        }
        if (! Schema::hasColumn('talento_weekly_rules', 'bono_calificacion')) {
            Schema::table('talento_weekly_rules', function (Blueprint $table) {
                $table->decimal('bono_calificacion', 10, 2)->nullable()->after('calidad_max_db');
                $table->decimal('calificacion_minima', 3, 2)->nullable()->after('bono_calificacion');
            });
        }
    }

    public function down(): void
    {
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            foreach (['bono_calificacion', 'calificacion_minima'] as $columna) {
                if (Schema::hasColumn('talento_weekly_rules', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
        Schema::dropIfExists('talento_calificaciones_trabajo');
    }
};
