<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2363 — Interruptor «A la venta» en cada plan de Internet (decisión de Irving, 10-dic).
 *
 * JARVIS y los bots de WhatsApp (Soporte y Ventas) solo ofrecen los planes a la venta. Antes no
 * había forma de distinguirlos y se ofrecían también los internos (EMPLEADOS, Club_Meganet…).
 *
 * Al instalarse: encendidos todos los de precio mayor a $0, menos los que dicen EMPLEADO; el resto
 * se ajusta a mano en Planes → Internet. Un plan nuevo nace a la venta (la casilla viene marcada).
 */
return new class extends Migration
{
    private const CAMPO = 'a_la_venta';

    public function up(): void
    {
        if (!Schema::hasTable('internets')) {
            return;
        }

        if (!Schema::hasColumn('internets', self::CAMPO)) {
            Schema::table('internets', function (Blueprint $table) {
                $table->boolean(self::CAMPO)->default(true)->after('price');
            });
            // Solo al crear la columna: si la migración se repite, no pisa lo que ya se ajustó a mano.
            $this->marcarIniciales();
        }

        $moduloId = Schema::hasTable('modules') ? DB::table('modules')->where('name', 'Internet')->value('id') : null;
        if (!$moduloId) {
            return;
        }
        $ahora = now();

        if (Schema::hasTable('field_modules') && !DB::table('field_modules')->where('module_id', $moduloId)->where('name', self::CAMPO)->exists()) {
            DB::table('field_modules')->insert([
                'module_id'        => $moduloId,
                'include'          => 1,
                'name'             => self::CAMPO,
                'type'             => '16', // input-checkbox, como «IVA Incluido»
                'label'            => 'A la venta',
                'hint'             => 'JARVIS y los bots de WhatsApp solo ofrecen los planes a la venta. Apágalo en los planes internos (empleados, cortesías).',
                'placeholder'      => 'a la venta',
                'options'          => '[]',
                'inputGroup'       => '',
                'inputGroupEnd'    => '',
                'position'         => 5,
                'disabled'         => 0,
                'default_value'    => '1',
                'partition'        => '',
                'additional_field' => 0,
                'class_col'        => 'full',
                'class_label'      => 'col-sm-12 col-md-3 col-form-label text-md-end pr-2 text-sm-center',
                'class_field'      => 'col-sm-12 col-md-9',
                'created_at'       => $ahora,
                'updated_at'       => $ahora,
            ]);
        }

        if (Schema::hasTable('column_datatable_modules') && !DB::table('column_datatable_modules')->where('module_id', $moduloId)->where('name', self::CAMPO)->exists()) {
            DB::table('column_datatable_modules')->insert([
                'module_id'  => $moduloId,
                'name'       => self::CAMPO,
                'label'      => 'A la venta',
                'active'     => '1',
                'order'      => '2',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    /** Encendidos los que tienen precio; apagados los de $0 y los de empleados. Pública para la prueba. */
    public function marcarIniciales(): void
    {
        DB::table('internets')->update([self::CAMPO => true]);
        DB::table('internets')
            ->where(fn ($q) => $q->where('price', '<=', 0)->orWhereNull('price')->orWhereRaw('UPPER(title) LIKE ?', ['%EMPLEADO%']))
            ->update([self::CAMPO => false]);
    }

    public function down(): void
    {
        $moduloId = Schema::hasTable('modules') ? DB::table('modules')->where('name', 'Internet')->value('id') : null;
        if ($moduloId) {
            if (Schema::hasTable('field_modules')) {
                DB::table('field_modules')->where('module_id', $moduloId)->where('name', self::CAMPO)->delete();
            }
            if (Schema::hasTable('column_datatable_modules')) {
                DB::table('column_datatable_modules')->where('module_id', $moduloId)->where('name', self::CAMPO)->delete();
            }
        }
        if (Schema::hasTable('internets') && Schema::hasColumn('internets', self::CAMPO)) {
            Schema::table('internets', function (Blueprint $table) {
                $table->dropColumn(self::CAMPO);
            });
        }
    }
};
