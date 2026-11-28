<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1200, Fase E1 — cada colaborador y cada tipo de orden pueden quedar ligados a un área.
 *
 * - `talento_colaboradores.talento_area_id`: nullable y SIN backfill (no se tocan los datos de las
 *   personas). Mientras esté vacío, el área se deduce del departamento (Support\AreaColaborador);
 *   se fija sola cuando el colaborador entra a un equipo (Fase E2).
 * - `talento_work_order_types.talento_area_id`: los tipos de planta externa quedan en el área
 *   «Planta externa». El campo `area` (cliente/planta_externa) no cambia: lo siguen usando las
 *   Fases A a C para agrupar el selector.
 *
 * Aditiva e idempotente; down() quita solo lo que agrega.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('talento_colaboradores', 'talento_area_id')) {
            Schema::table('talento_colaboradores', function (Blueprint $table) {
                $table->unsignedBigInteger('talento_area_id')->nullable()->after('department');
                $table->foreign('talento_area_id', 'tcol_area_fk')
                    ->references('id')->on('talento_areas')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('talento_work_order_types', 'talento_area_id')) {
            Schema::table('talento_work_order_types', function (Blueprint $table) {
                $table->unsignedBigInteger('talento_area_id')->nullable()->after('area');
                $table->foreign('talento_area_id', 'twot_area_fk')
                    ->references('id')->on('talento_areas')
                    ->nullOnDelete();
            });
        }

        $plantaExterna = DB::table('talento_areas')->where('nombre', 'Planta externa')->value('id');
        if ($plantaExterna) {
            DB::table('talento_work_order_types')
                ->where('area', 'planta_externa')
                ->whereNull('talento_area_id')
                ->update(['talento_area_id' => $plantaExterna]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_work_order_types', 'talento_area_id')) {
            Schema::table('talento_work_order_types', function (Blueprint $table) {
                $table->dropForeign('twot_area_fk');
                $table->dropColumn('talento_area_id');
            });
        }

        if (Schema::hasColumn('talento_colaboradores', 'talento_area_id')) {
            Schema::table('talento_colaboradores', function (Blueprint $table) {
                $table->dropForeign('tcol_area_fk');
                $table->dropColumn('talento_area_id');
            });
        }
    }
};
