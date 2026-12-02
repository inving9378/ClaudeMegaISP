<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 30-nov-2026 (David e Irving): cada medición de velocidad de una orden, leída en el MikroTik del cliente (lo que pasa
 * por su interfaz PPPoE mientras la app genera tráfico). Solo agrega una tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_orden_velocidad')) {
            return;
        }
        Schema::create('talento_orden_velocidad', function (Blueprint $t) {
            $t->id();
            $t->string('origen', 20);                          // task | work_order
            $t->unsignedBigInteger('orden_id');
            $t->unsignedBigInteger('servicio_id')->nullable(); // client_internet_services
            $t->unsignedBigInteger('user_id')->nullable();     // quién midió
            $t->string('fase', 10);                            // bajada | subida
            $t->unsignedBigInteger('pico_bps')->nullable();    // lo más alto que pasó en un segundo
            $t->unsignedBigInteger('promedio_bps')->nullable();
            $t->unsignedBigInteger('plan_bps')->nullable();    // velocidad del plan en esa dirección
            $t->unsignedSmallInteger('muestras')->default(0);
            $t->boolean('en_linea')->nullable();               // el PPPoE del cliente estaba conectado
            $t->string('motivo', 255)->nullable();             // por qué no se pudo medir
            $t->timestamp('created_at')->nullable();
            $t->index(['origen', 'orden_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_orden_velocidad');
    }
};
