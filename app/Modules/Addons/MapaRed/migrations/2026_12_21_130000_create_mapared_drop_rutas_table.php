<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3274 — longitud del trazo estimado caja→cliente por postes, aparte de `mapared_drops.longitud_m`
 * (esa la usan inventario y la potencia esperada). Solo aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_drop_rutas')) {
            Schema::create('mapared_drop_rutas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('caja_layer_id');
                $table->unsignedBigInteger('client_main_information_id');
                $table->decimal('longitud_ruta_m', 10, 2);
                $table->timestamps();
                $table->unique(['caja_layer_id', 'client_main_information_id'], 'mapared_drop_rutas_par_unico');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_drop_rutas');
    }
};
