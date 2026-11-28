<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1200, Fase E6 — familia de los tipos de orden de planta externa (agrupa el selector del modal).
 *
 * - Columna `familia` nullable: un tipo sin familia sale aparte, igual que hoy.
 * - Familias decididas por Irving (12-nov), asignadas por NOMBRE de tipo, nunca por id (los ids
 *   cambian entre dev y prod). Si un tipo no existe en esta base, no pasa nada. «Administración de
 *   zonas» y «Listar ID de clientes» quedan sin familia hasta que Irving decida.
 * - Un solo borrador, el de la familia que no tiene tipo: «Mantenimiento preventivo y correctivo
 *   (borrador)», INACTIVO, con una plantilla también inactiva que pide al crear la «Modalidad»
 *   (Preventivo / Correctivo). Irving lo completa en «Plantillas de orden».
 *
 * Aditiva e idempotente; down() quita solo lo que crea (el borrador solo si no tiene órdenes).
 */
return new class extends Migration
{
    private const FAMILIA_POR_TIPO = [
        'Habilitar caja'                  => 'Implementación de cierres de empalme y NAPs',
        'Instalaciones de planta externa' => 'Implementación de red',
        'Montaje de fibra óptica'         => 'Implementación de red',
        'Cambio de domicilio externa'     => 'Implementación de red',
        'Obra civil'                      => 'Obra civil',
    ];

    private const BORRADOR = 'Mantenimiento preventivo y correctivo (borrador)';
    private const FAMILIA_BORRADOR = 'Mantenimiento preventivo y correctivo';

    public function up(): void
    {
        if (! Schema::hasColumn('talento_work_order_types', 'familia')) {
            Schema::table('talento_work_order_types', function (Blueprint $table) {
                $table->string('familia', 80)->nullable()->after('talento_area_id');
            });
        }

        foreach (self::FAMILIA_POR_TIPO as $tipo => $familia) {
            DB::table('talento_work_order_types')
                ->where('name', $tipo)->where('area', 'planta_externa')->whereNull('familia')
                ->update(['familia' => $familia]);
        }

        $tipoId = DB::table('talento_work_order_types')->where('name', self::BORRADOR)->value('id');
        if (! $tipoId) {
            $tipoId = DB::table('talento_work_order_types')->insertGetId([
                'name' => self::BORRADOR, 'category' => 'campo', 'area' => 'planta_externa',
                'talento_area_id' => DB::table('talento_areas')->where('nombre', 'Planta externa')->value('id'),
                'familia' => self::FAMILIA_BORRADOR, 'project_id' => null, 'color' => null,
                'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'inicia_garantia' => false,
                'active' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if (! DB::table('talento_work_order_templates')->where('type_id', $tipoId)->exists()) {
            DB::table('talento_work_order_templates')->insert([
                'type_id' => $tipoId, 'name' => 'Mantenimiento', 'title' => 'Mantenimiento',
                'description' => null, 'priority' => 'Media', 'estimated_minutes' => null,
                'fields' => json_encode([[
                    'key' => 'modalidad', 'label' => 'Modalidad', 'type' => 'seleccion', 'when' => 'creacion',
                    'options' => ['Preventivo', 'Correctivo'], 'required' => true, 'sort_order' => 10, 'identificador' => true,
                ]], JSON_UNESCAPED_UNICODE),
                'checklist' => json_encode([]),
                'active' => false, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $tipoId = DB::table('talento_work_order_types')->where('name', self::BORRADOR)->value('id');
        if ($tipoId && ! DB::table('tasks')->where('talento_type_id', $tipoId)->exists()) {
            DB::table('talento_work_order_templates')->where('type_id', $tipoId)->delete();
            DB::table('talento_work_order_types')->where('id', $tipoId)->delete();
        }

        if (Schema::hasColumn('talento_work_order_types', 'familia')) {
            Schema::table('talento_work_order_types', function (Blueprint $table) {
                $table->dropColumn('familia');
            });
        }
    }
};
