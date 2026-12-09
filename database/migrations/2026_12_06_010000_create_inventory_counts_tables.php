<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2485 — conteo físico cíclico (aditiva): cabecera, líneas y marca del movimiento de ajuste. */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('inventory_counts')) {
            Schema::create('inventory_counts', function (Blueprint $t) {
                $t->id();
                $t->string('modelable_type');           // InventoryStore | User (técnico)
                $t->unsignedBigInteger('modelable_id');
                $t->boolean('ciego')->default(false);
                $t->string('status', 20)->default('abierto'); // abierto|cerrado|ajustado|revertido|cancelado
                $t->text('notas')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->timestamp('approved_at')->nullable();
                $t->unsignedBigInteger('reverted_by')->nullable();
                $t->timestamp('reverted_at')->nullable();
                $t->timestamps();
                $t->index(['modelable_type', 'modelable_id']);
            });
        }
        if (! Schema::hasTable('inventory_count_lines')) {
            Schema::create('inventory_count_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('inventory_count_id')->index();
                $t->unsignedBigInteger('inventory_item_id');
                $t->integer('system_qty')->default(0);  // foto al abrir
                $t->integer('counted_qty')->nullable();
                $t->integer('ajuste_qty')->nullable();  // lo aplicado al aprobar
                $t->string('notas', 500)->nullable();
                $t->unsignedBigInteger('adjust_movement_id')->nullable();
                $t->unsignedBigInteger('revert_movement_id')->nullable();
                $t->timestamps();
                $t->unique(['inventory_count_id', 'inventory_item_id'], 'icl_count_item_unique');
            });
        }
        if (! Schema::hasColumn('inventory_movements', 'inventory_count_id')) {
            Schema::table('inventory_movements', function (Blueprint $t) {
                $t->unsignedBigInteger('inventory_count_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventory_movements', 'inventory_count_id')) {
            Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropColumn('inventory_count_id'));
        }
        Schema::dropIfExists('inventory_count_lines');
        Schema::dropIfExists('inventory_counts');
    }
};
