<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3024 (fase 2 de #3019/#3004, opción B) — capturas «antes/después» de la potencia de una caja y sus lecturas.
 * layer_id / user_id / puerto_id son FK lógicas (sin constraint). Solo aditiva; revertir: down() borra ambas tablas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_potencia_capturas')) {
            Schema::create('mapared_potencia_capturas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('tipo', 10); // antes | despues
                $table->timestamp('capturada_at')->nullable();
                $table->timestamps();
                $table->index(['layer_id', 'capturada_at'], 'mpc_layer_fecha');
            });
        }

        if (! Schema::hasTable('mapared_potencia_captura_lecturas')) {
            Schema::create('mapared_potencia_captura_lecturas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('captura_id');
                $table->unsignedBigInteger('puerto_id')->nullable();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('onu_id')->nullable();
                $table->decimal('rx_dbm', 6, 2)->nullable();
                $table->decimal('tx_dbm', 6, 2)->nullable();
                $table->string('estado_onu', 20)->nullable();
                $table->timestamp('leida_at')->nullable();
                $table->boolean('en_vivo')->default(false);
                $table->timestamps();
                $table->index('captura_id', 'mpcl_captura');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_potencia_captura_lecturas');
        Schema::dropIfExists('mapared_potencia_capturas');
    }
};
