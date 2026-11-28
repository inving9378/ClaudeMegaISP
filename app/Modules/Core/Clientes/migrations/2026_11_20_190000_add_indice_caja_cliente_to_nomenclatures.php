<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #1931 — índice compuesto para contar puertos libres por caja sin recorrer todo el catálogo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nomenclatures', function (Blueprint $table) {
            $table->index(['mapared_layer_id', 'client_id'], 'nomenclatures_caja_cliente_index');
        });
    }

    public function down(): void
    {
        Schema::table('nomenclatures', function (Blueprint $table) {
            $table->dropIndex('nomenclatures_caja_cliente_index');
        });
    }
};
