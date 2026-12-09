<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2542 (E7 de #2516) — Cambio de herramienta por desgaste. Aditiva: solo crea su tabla; down() la quita.
 * Un renglón = un cambio: la usada queda de baja como dañada (folio BAJ-, movimiento aceptado que la saca de la
 * custodia del colaborador) y la nueva se entrega por el flujo con confirmación de #2537 (folio ENT-).
 * estado: solicitado | completado | rechazado. origen: colaborador | almacen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventario_cambios_desgaste')) {
            return;
        }
        Schema::create('inventario_cambios_desgaste', function (Blueprint $t) {
            $t->id();
            $t->string('folio', 20)->unique();
            $t->string('estado', 20)->default('solicitado');
            $t->string('origen', 20);
            $t->unsignedBigInteger('colaborador_user_id');
            $t->unsignedBigInteger('inventory_item_id');
            $t->decimal('cantidad', 12, 3);
            $t->text('motivo');
            $t->unsignedBigInteger('solicitado_por_user_id')->nullable();
            $t->unsignedBigInteger('inventory_store_id')->nullable();
            $t->string('baja_folio', 20)->nullable()->unique();
            $t->unsignedBigInteger('baja_movement_id')->nullable();
            $t->unsignedBigInteger('entrega_id')->nullable();
            $t->unsignedBigInteger('resuelto_por_user_id')->nullable();
            $t->timestamp('resuelto_at')->nullable();
            $t->text('motivo_rechazo')->nullable();
            $t->timestamps();
            $t->index(['estado', 'id'], 'inv_cambios_desgaste_estado_idx');
            $t->index('colaborador_user_id', 'inv_cambios_desgaste_colab_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_cambios_desgaste');
    }
};
