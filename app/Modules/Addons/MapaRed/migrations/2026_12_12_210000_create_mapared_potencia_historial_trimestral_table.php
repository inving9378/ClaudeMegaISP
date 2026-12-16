<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2874 (F2 de #2861) — historial de potencia por caja: la primera medición y una por trimestre, para siempre
 * (sin compactar ni purgar). Un registro por caja y periodo (AAAA-T): único, así el comando es idempotente.
 * layer_id es FK lógica a mapared_layers (sin constraint). Solo aditiva; revertir: down() borra la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_potencia_historial_trimestral')) {
            return;
        }
        Schema::create('mapared_potencia_historial_trimestral', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('layer_id');
            $table->date('fecha');
            $table->string('tipo', 12); // primera | trimestral
            $table->string('periodo', 7); // AAAA-T
            $table->decimal('rx_mejor_dbm', 6, 2)->nullable(); // lo que se grafica
            $table->decimal('esperada_dbm', 6, 2)->nullable();
            $table->decimal('real_salida_dbm', 6, 2)->nullable(); // real a la salida del splitter
            $table->decimal('rx_peor_dbm', 6, 2)->nullable();
            $table->unsignedInteger('clientes_con_lectura')->default(0);
            $table->string('origen', 30)->default('comando');
            $table->timestamps();
            $table->unique(['layer_id', 'periodo'], 'mpht_layer_periodo_unico');
            $table->index('fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_potencia_historial_trimestral');
    }
};
