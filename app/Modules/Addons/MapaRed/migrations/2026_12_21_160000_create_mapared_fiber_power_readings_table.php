<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3298 (F1 de #3262) — potencia de llegada por hilo en una caja de empalme. Cada captura es un renglón nuevo.
 * layer_id = caja (mapared_layers.id); fiber_id = mapared_fibers.id (el hilo, no el layer de la ruta).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_fiber_power_readings')) {
            return;
        }

        Schema::create('mapared_fiber_power_readings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('layer_id');
            $table->unsignedBigInteger('fiber_id');
            $table->decimal('dbm', 6, 2);
            $table->dateTime('medido_at');
            $table->unsignedBigInteger('medido_por');
            $table->unsignedBigInteger('user_id');
            $table->string('nota', 255)->nullable();
            $table->unsignedBigInteger('orden_id')->nullable();
            $table->timestamps();

            $table->index(['layer_id', 'fiber_id', 'medido_at', 'id'], 'mapared_fpr_caja_hilo_fecha');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_fiber_power_readings');
    }
};
