<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2484 (Paso 2 de #2427) — plantilla de consumo promedio por tipo de orden y columnas de consumo sugerido /
 * excedente en el checklist de la orden. Solo agrega; down() lo quita.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventario_consumo_plantillas')) {
            Schema::create('inventario_consumo_plantillas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('talento_type_id');
                $t->unsignedBigInteger('inventory_item_id');
                $t->decimal('cantidad', 10, 2);
                $t->string('unidad', 10)->default('pieza'); // pieza | metro
                $t->timestamps();
                $t->unique(['talento_type_id', 'inventory_item_id'], 'inv_consumo_tipo_item_uq');
            });
        }
        Schema::table('talento_work_order_checklist_items', function (Blueprint $t) {
            if (! Schema::hasColumn('talento_work_order_checklist_items', 'consumo_sugerido')) {
                $t->decimal('consumo_sugerido', 10, 2)->nullable();
                $t->boolean('consumo_sin_medir')->default(false);
                $t->string('excedente_motivo', 40)->nullable();
                $t->string('excedente_texto', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('talento_work_order_checklist_items', function (Blueprint $t) {
            foreach (['consumo_sugerido', 'consumo_sin_medir', 'excedente_motivo', 'excedente_texto'] as $c) {
                if (Schema::hasColumn('talento_work_order_checklist_items', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('inventario_consumo_plantillas');
    }
};
