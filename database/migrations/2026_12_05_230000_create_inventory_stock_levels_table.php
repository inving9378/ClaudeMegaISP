<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2486 — mínimo/máximo por artículo y por almacén (aditiva) + marca de «aviso enviado». */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inventory_stock_levels')) {
            return;
        }
        Schema::create('inventory_stock_levels', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('inventory_item_id');
            $t->unsignedBigInteger('inventory_store_id');
            $t->decimal('minimo', 12, 2)->default(0);
            $t->decimal('maximo', 12, 2)->default(0);
            $t->timestamp('aviso_enviado_at')->nullable();
            $t->timestamps();
            $t->unique(['inventory_item_id', 'inventory_store_id'], 'isl_item_store_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_levels');
    }
};
