<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asistencia y puntualidad en la regla del puesto (18-nov-2026, F2). Van en la regla que pone el sueldo:
 *  - hora_entrada + tolerancia_min: cuándo es retardo (la hora de la ficha, si la tiene, manda);
 *  - bono_asistencia: si en la semana no tuvo faltas ni días sin justificar;
 *  - bono_puntualidad: además, sin retardos;
 *  - descuento_retardo: por cada retardo; queda pendiente de que un supervisor lo confirme.
 * Null = ese bloque no aplica. Ver AsistenciaSemanaService.
 */
return new class extends Migration
{
    private const COLUMNAS = ['hora_entrada', 'tolerancia_min', 'bono_asistencia', 'bono_puntualidad', 'descuento_retardo'];

    public function up(): void
    {
        if (Schema::hasColumn('talento_weekly_rules', 'hora_entrada')) {
            return;
        }
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            $table->time('hora_entrada')->nullable()->after('base_salary');
            $table->unsignedSmallInteger('tolerancia_min')->nullable()->after('hora_entrada');
            $table->decimal('bono_asistencia', 10, 2)->nullable()->after('tolerancia_min');
            $table->decimal('bono_puntualidad', 10, 2)->nullable()->after('bono_asistencia');
            $table->decimal('descuento_retardo', 10, 2)->nullable()->after('bono_puntualidad');
        });
    }

    public function down(): void
    {
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            foreach (self::COLUMNAS as $columna) {
                if (Schema::hasColumn('talento_weekly_rules', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
    }
};
