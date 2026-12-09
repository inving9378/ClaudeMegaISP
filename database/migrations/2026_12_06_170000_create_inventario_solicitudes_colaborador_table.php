<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2538 — «Mi inventario» del colaborador: solicitudes que el colaborador deja para el responsable del almacén
 * (devolver un préstamo, cambio de herramienta por desgaste). Aditiva: crea una tabla nueva; down() quita solo esa tabla.
 * El movimiento físico lo hace el almacén (devolución) o E7 (cambio): aquí solo queda registrada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventario_solicitudes_colaborador')) {
            return;
        }
        Schema::create('inventario_solicitudes_colaborador', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20); // devolucion | cambio_desgaste
            $t->string('estado', 20)->default('pendiente'); // pendiente | atendida | cancelada
            $t->unsignedBigInteger('user_id'); // el colaborador que la pide
            $t->unsignedBigInteger('inventory_item_id');
            $t->unsignedBigInteger('inventory_store_id')->nullable();
            $t->unsignedBigInteger('entrega_linea_id')->nullable(); // renglón del préstamo (devolución)
            $t->decimal('cantidad', 12, 2)->default(1);
            $t->text('motivo')->nullable();
            $t->timestamp('atendida_at')->nullable();
            $t->unsignedBigInteger('atendida_por_user_id')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'estado'], 'inv_sol_col_user_estado_idx');
            $t->index(['inventory_store_id', 'estado'], 'inv_sol_col_store_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_solicitudes_colaborador');
    }
};
