<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1202 punto 4 — descuento de material de la custodia del técnico. Cada material de la orden puede
 * ligarse a un artículo del inventario (se cuenta por pieza); al validarse la orden se descuenta de la
 * custodia del responsable y aquí queda cuánto se descontó, cuánto faltó, de quién y con qué movimiento.
 * Solo agrega columnas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talento_work_order_checklist_items', function (Blueprint $table) {
            if (! Schema::hasColumn('talento_work_order_checklist_items', 'inventory_item_id')) {
                $table->unsignedBigInteger('inventory_item_id')->nullable()->after('unidad');
                $table->index('inventory_item_id', 'talento_wo_checklist_inventory_item_idx');
            }
            if (! Schema::hasColumn('talento_work_order_checklist_items', 'custodia_at')) {
                $table->unsignedInteger('custodia_descontada')->nullable()->after('cantidad_usada');
                $table->unsignedInteger('custodia_faltante')->nullable()->after('custodia_descontada');
                $table->unsignedBigInteger('custodia_user_id')->nullable()->after('custodia_faltante');
                $table->unsignedBigInteger('custodia_movimiento_id')->nullable()->after('custodia_user_id');
                $table->timestamp('custodia_at')->nullable()->after('custodia_movimiento_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('talento_work_order_checklist_items', function (Blueprint $table) {
            if (Schema::hasColumn('talento_work_order_checklist_items', 'custodia_at')) {
                $table->dropColumn(['custodia_descontada', 'custodia_faltante', 'custodia_user_id', 'custodia_movimiento_id', 'custodia_at']);
            }
            if (Schema::hasColumn('talento_work_order_checklist_items', 'inventory_item_id')) {
                $table->dropIndex('talento_wo_checklist_inventory_item_idx');
                $table->dropColumn('inventory_item_id');
            }
        });
    }
};
