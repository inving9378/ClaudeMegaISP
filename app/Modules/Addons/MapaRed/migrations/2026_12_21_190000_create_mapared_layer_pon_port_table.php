<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3251 (fase 2 de #3134) — vínculo región-zona ↔ puerto PON del mapa, siempre por id. Una región tiene
 * un puerto; varias regiones pueden apuntar al mismo. `layer_id` = mapared_layers.id (dialog=region) y
 * `device_port_id` = mapared_devices_ports.id (FK lógicas). Solo aditiva, sin backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_layer_pon_port')) {
            return;
        }

        Schema::create('mapared_layer_pon_port', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('layer_id')->unique();
            $table->unsignedBigInteger('device_port_id')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_layer_pon_port');
    }
};
