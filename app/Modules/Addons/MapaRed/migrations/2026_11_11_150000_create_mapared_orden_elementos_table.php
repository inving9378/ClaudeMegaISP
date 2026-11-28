<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1305 (diagnóstico #1304) — vínculos orden ↔ elemento de mapa para "convertir a red principal".
 * Tabla aditiva. MySQL no tiene índice único parcial: se emula con una columna generada
 * `activo_key` (NULL si el vínculo está revertido) + índice único → un elemento no puede estar
 * en dos órdenes vigentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_orden_elementos')) {
            return;
        }
        Schema::create('mapared_orden_elementos', function (Blueprint $table) {
            $table->id();
            $table->string('orden_tipo', 30); // task | talento_work_order
            $table->unsignedBigInteger('orden_id');
            $table->string('elemento_tipo', 10); // layer | cable
            $table->unsignedBigInteger('elemento_id');
            $table->string('estado', 15)->default('vinculado'); // vinculado | convertido | revertido
            $table->unsignedBigInteger('convertido_por')->nullable();
            $table->timestamp('convertido_at')->nullable();
            $table->json('estado_previo')->nullable();
            $table->timestamps();

            $table->string('activo_key', 40)->nullable()
                ->virtualAs("IF(estado = 'revertido', NULL, CONCAT(elemento_tipo, ':', elemento_id))");

            $table->unique('activo_key', 'mapared_orden_elem_activo_unq');
            $table->index(['orden_tipo', 'orden_id'], 'mapared_orden_elem_orden_idx');
            $table->index(['elemento_tipo', 'elemento_id'], 'mapared_orden_elem_elem_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_orden_elementos');
    }
};
