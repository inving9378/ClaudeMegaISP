<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2540 (E4 de #2516) — características del artículo como pares clave/valor (p. ej. «Color: negro»).
 * Aditiva: tabla nueva; el down quita solo esta tabla. No toca inventory_items ni ningún dato existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventory_item_caracteristicas')) {
            return;
        }
        Schema::create('inventory_item_caracteristicas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->string('clave', 100);
            $t->string('valor', 255)->nullable();
            $t->unsignedInteger('orden')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index(['inventory_item_id', 'orden'], 'inv_item_carac_item_orden_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_item_caracteristicas');
    }
};
