<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2487 — Documento de entrega/devolución de material (folio) que agrupa movimientos pendientes. Aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventario_entregas')) {
            Schema::create('inventario_entregas', function (Blueprint $t) {
                $t->id();
                $t->string('folio', 20)->unique();
                $t->string('tipo', 3); // ENT (almacén→técnico) | DEV (técnico→almacén)
                $t->unsignedBigInteger('inventory_store_id');
                $t->unsignedBigInteger('tecnico_user_id');
                $t->unsignedBigInteger('entregado_por_user_id')->nullable();
                $t->string('estado', 20)->default('pendiente'); // pendiente | aceptada | en_disputa | cancelada
                $t->text('nota')->nullable();
                $t->text('nota_diferencia')->nullable();
                $t->timestamp('resuelta_at')->nullable();
                $t->unsignedBigInteger('resuelta_por_user_id')->nullable();
                $t->timestamps();
                $t->index(['tecnico_user_id', 'estado']);
                $t->index('inventory_store_id');
            });
        }
        if (! Schema::hasTable('inventario_entrega_lineas')) {
            Schema::create('inventario_entrega_lineas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('entrega_id');
                $t->unsignedBigInteger('inventory_item_id');
                $t->double('cantidad');
                $t->unsignedBigInteger('inventory_movement_id')->nullable();
                $t->timestamps();
                $t->index('entrega_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_entrega_lineas');
        Schema::dropIfExists('inventario_entregas');
    }
};
