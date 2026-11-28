<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 26-nov-2026 (pedido del jefe de planta externa): al sacar la orden de un pin salen las mismas carpetas que al
 * ponerlo, y faltaba «Mantenimiento preventivo y correctivo», que desde el 12-nov (#1200 E6) era un borrador
 * apagado. Se prende con su plantilla (la «Modalidad» Preventivo / Correctivo) y el proyecto de los demás tipos de
 * planta externa. Por nombre, nunca por id; si no existe en esta base, no hace nada. down() lo deja como estaba.
 */
return new class extends Migration
{
    private const BORRADOR = 'Mantenimiento preventivo y correctivo (borrador)';
    private const NOMBRE = 'Mantenimiento preventivo y correctivo';

    public function up(): void
    {
        $tipo = DB::table('talento_work_order_types')->where('area', 'planta_externa')->where('name', self::BORRADOR)->first();
        if (! $tipo) {
            return;
        }
        $proyecto = $tipo->project_id
            ?? DB::table('talento_work_order_types')->where('area', 'planta_externa')->where('name', 'Obra civil')->value('project_id')
            ?? DB::table('talento_work_order_types')->where('area', 'planta_externa')->where('active', true)->whereNotNull('project_id')->orderBy('id')->value('project_id');

        DB::table('talento_work_order_types')->where('id', $tipo->id)
            ->update(['name' => self::NOMBRE, 'active' => true, 'project_id' => $proyecto, 'updated_at' => now()]);
        DB::table('talento_work_order_templates')->where('type_id', $tipo->id)->where('name', 'Mantenimiento')
            ->update(['active' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        $tipo = DB::table('talento_work_order_types')->where('area', 'planta_externa')->where('name', self::NOMBRE)->first();
        if (! $tipo) {
            return;
        }
        DB::table('talento_work_order_types')->where('id', $tipo->id)
            ->update(['name' => self::BORRADOR, 'active' => false, 'project_id' => null, 'updated_at' => now()]);
        DB::table('talento_work_order_templates')->where('type_id', $tipo->id)->where('name', 'Mantenimiento')
            ->update(['active' => false, 'updated_at' => now()]);
    }
};
