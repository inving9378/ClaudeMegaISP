<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2345 — registro de los ligados automáticos cliente → puerto de splitter (auditoría y Deshacer). Solo aditiva. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('mapared_ligados_automaticos')) {
            return;
        }
        Schema::create('mapared_ligados_automaticos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('layer_id');
            $table->unsignedSmallInteger('puerto');
            $table->unsignedBigInteger('nomenclatura_id');
            // ligado | pendiente | descartado | liberado | deshecho
            $table->string('estado', 20);
            $table->string('motivo', 255)->nullable();
            $table->string('origen', 20)->default('automatico');
            $table->unsignedBigInteger('connection_id')->nullable();
            $table->unsignedBigInteger('splitter_port_id')->nullable();
            $table->unsignedBigInteger('cliente_port_id')->nullable();
            // Lo que el ligado tuvo que crear en la caja (tarjeta del cliente en la bandeja): solo eso se quita al deshacer.
            $table->json('creado')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('cerrado_por')->nullable();
            $table->timestamp('cerrado_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'estado'], 'mapared_ligados_cliente_index');
            $table->index(['estado', 'layer_id'], 'mapared_ligados_estado_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_ligados_automaticos');
    }
};
