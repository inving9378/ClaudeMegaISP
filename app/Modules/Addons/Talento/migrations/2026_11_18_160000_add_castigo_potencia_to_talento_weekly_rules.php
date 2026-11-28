<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Castigo por potencia baja del cliente en la regla del puesto (18-nov-2026, plática Irving–David: «a
 * partir de -26 una pequeña penalización… y si pasan de -27, $200»). Dos escalones: si el cliente queda
 * en calidad_dbm_bajo o menos, descuento_calidad_bajo; si queda peor que calidad_dbm_fuera,
 * descuento_calidad_fuera. Vacíos = ese puesto no tiene castigo. El descuento se aplica como penalización
 * del tipo «Potencia baja del cliente» (se puede apelar); el tipo nace inactivo para que no salga en la
 * lista de penalizaciones que se ponen a mano: su monto lo pone la regla. Aditiva.
 */
return new class extends Migration
{
    private const TIPO = 'Potencia baja del cliente';

    public function up(): void
    {
        if (! Schema::hasColumn('talento_weekly_rules', 'calidad_dbm_bajo')) {
            Schema::table('talento_weekly_rules', function (Blueprint $table) {
                $table->decimal('calidad_dbm_bajo', 5, 2)->nullable()->after('calidad_max_db');
                $table->decimal('descuento_calidad_bajo', 10, 2)->nullable()->after('calidad_dbm_bajo');
                $table->decimal('calidad_dbm_fuera', 5, 2)->nullable()->after('descuento_calidad_bajo');
                $table->decimal('descuento_calidad_fuera', 10, 2)->nullable()->after('calidad_dbm_fuera');
            });
        }
        if (! DB::table('talento_penalty_types')->where('name', self::TIPO)->exists()) {
            DB::table('talento_penalty_types')->insert([
                'name' => self::TIPO, 'category' => 'malpractice', 'penalty_kind' => 'event', 'amount' => 0,
                'active' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            foreach (['calidad_dbm_bajo', 'descuento_calidad_bajo', 'calidad_dbm_fuera', 'descuento_calidad_fuera'] as $columna) {
                if (Schema::hasColumn('talento_weekly_rules', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
        // El tipo se queda si ya tiene penalizaciones (son historia del pago).
        $tipo = DB::table('talento_penalty_types')->where('name', self::TIPO)->value('id');
        if ($tipo && ! DB::table('talento_penalties')->where('penalty_type_id', $tipo)->exists()) {
            DB::table('talento_penalty_types')->where('id', $tipo)->delete();
        }
    }
};
