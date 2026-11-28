<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regla de pago por puesto (17-nov-2026): la regla de desempeño pasa a ser el único lugar de la regla y
 * lleva también el sueldo base de la semana. La cuota del pago es su mínimo de puntos (min_sales con
 * metric_type 'tecnico'); cada punto arriba se paga a sueldo ÷ cuota, igual que con la regla de antes.
 * Null = la regla no pone sueldo (solo bono/penalización, como hasta hoy). Ver ReglaDePagoService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('talento_weekly_rules', 'base_salary')) {
            Schema::table('talento_weekly_rules', function (Blueprint $table) {
                $table->decimal('base_salary', 10, 2)->nullable()->after('metric_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_weekly_rules', 'base_salary')) {
            Schema::table('talento_weekly_rules', function (Blueprint $table) {
                $table->dropColumn('base_salary');
            });
        }
    }
};
