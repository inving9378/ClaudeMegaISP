<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2492 (Paso 6a de #2488) — historial de costo unitario por artículo. Solo agrega; down() lo quita. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventario_costos_historial')) {
            return;
        }
        Schema::create('inventario_costos_historial', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('inventory_item_id')->index();
            $t->decimal('costo', 12, 4);
            $t->string('unidad', 10)->default('pieza'); // pieza | metro
            $t->date('vigente_desde');
            $t->string('motivo', 200)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['inventory_item_id', 'vigente_desde'], 'inv_costos_item_vig_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_costos_historial');
    }
};
