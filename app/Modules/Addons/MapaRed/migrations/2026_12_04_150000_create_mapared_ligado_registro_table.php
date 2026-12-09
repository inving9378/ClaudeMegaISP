<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2390 — registro por fila creada o cambiada por `mapared:ligar-clientes-lotes` (Nomenclatura F4), para poder
 * revertir solo lo que hizo el comando. Solo aditiva; el down() borra solo esta tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_ligado_registro')) {
            return;
        }
        Schema::create('mapared_ligado_registro', function (Blueprint $t) {
            $t->id();
            $t->string('lote', 40)->index();
            $t->string('accion', 30); // conexion_creada | dueno_anotado
            $t->string('tabla', 60);
            $t->unsignedBigInteger('fila_id');
            $t->unsignedBigInteger('client_id')->nullable();
            $t->unsignedBigInteger('caja_layer_id')->nullable();
            $t->unsignedSmallInteger('puerto')->nullable();
            $t->json('antes')->nullable();
            $t->json('despues')->nullable();
            $t->timestamp('revertido_at')->nullable();
            $t->timestamps();
            $t->index(['tabla', 'fila_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_ligado_registro');
    }
};
