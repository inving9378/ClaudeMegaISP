<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calidad de la instalación en la regla del puesto (18-nov-2026, F2b): el bono por instalación con buena
 * potencia (HealthBonusService: la del cliente contra la referencia de su caja) deja de ser uno solo para
 * todos. Si la regla de sueldo del puesto trae bono_calidad, manda su monto y su pérdida máxima en dB; si
 * no, siguen los generales de Talento → Potencia de cajas. 0 = ese puesto no cobra este bono.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('talento_weekly_rules', 'bono_calidad')) {
            return;
        }
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            $table->decimal('bono_calidad', 10, 2)->nullable()->after('descuento_retardo');
            $table->decimal('calidad_max_db', 4, 2)->nullable()->after('bono_calidad');
        });
    }

    public function down(): void
    {
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            foreach (['bono_calidad', 'calidad_max_db'] as $columna) {
                if (Schema::hasColumn('talento_weekly_rules', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
    }
};
