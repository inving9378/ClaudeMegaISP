<?php

use App\Modules\Core\Configuracion\Models\FieldType;
use App\Models\Module;
use Illuminate\Database\Migrations\Migration;

/**
 * #2447 (2427-F1) — aditiva e idempotente: campo «Unidad» (Pieza / Metro) en el alta y edición
 * de artículo de inventario. La columna inventory_items.unidad ya existe (#2430).
 */
return new class extends Migration
{
    public function up(): void
    {
        $module = Module::where('name', 'InventoryItem')->first();
        if (!$module) {
            return;
        }

        $module->fields()->firstOrCreate(
            ['module_id' => $module->id, 'name' => 'unidad'],
            [
                'type' => FieldType::where('name', 'select-component')->value('id'),
                'label' => 'Unidad',
                'placeholder' => 'Seleccione la unidad',
                'value' => 'pieza',
                'default_value' => 'pieza',
                'options' => json_encode(['pieza' => 'Pieza', 'metro' => 'Metro']),
                'position' => 6,
                'include' => true,
                'additional_field' => false,
                'class_col' => 'full',
                'class_label' => 'col-sm-12 col-md-3 col-form-label text-md-end pr-2 text-sm-center',
                'class_field' => 'col-sm-12 col-md-9',
            ]
        );
    }

    public function down(): void
    {
        $module = Module::where('name', 'InventoryItem')->first();
        if ($module) {
            $module->fields()->where('name', 'unidad')->delete();
        }
    }
};
