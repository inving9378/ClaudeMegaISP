<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2528: índice aditivo para buscar la zona de un artículo en un almacén (la tabla de Artículos la busca por
 * inventory_item_id + inventory_store_id y la tabla solo tenía la llave primaria). down() quita solo este índice.
 */
return new class extends Migration
{
    private const INDICE = 'inv_item_store_zones_item_store_index';

    public function up(): void
    {
        if (Schema::hasIndex('inventory_item_store_zones', self::INDICE)) {
            return;
        }
        Schema::table('inventory_item_store_zones', function (Blueprint $table) {
            $table->index(['inventory_item_id', 'inventory_store_id'], self::INDICE);
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('inventory_item_store_zones', self::INDICE)) {
            return;
        }
        Schema::table('inventory_item_store_zones', function (Blueprint $table) {
            $table->dropIndex(self::INDICE);
        });
    }
};
