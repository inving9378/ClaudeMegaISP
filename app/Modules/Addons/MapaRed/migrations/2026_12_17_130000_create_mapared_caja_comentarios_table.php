<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3231 — comentarios del Historial de una caja (opcionalmente ligados a una orden). Aditiva: el down() quita la tabla. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_caja_comentarios')) {
            return;
        }
        Schema::create('mapared_caja_comentarios', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('layer_id');
            $t->string('orden_origen', 20)->nullable(); // task | work_order
            $t->unsignedBigInteger('orden_id')->nullable();
            $t->date('fecha');
            $t->text('texto');
            $t->unsignedBigInteger('usuario_id');
            $t->timestamp('retirado_at')->nullable();
            $t->unsignedBigInteger('retirado_por')->nullable();
            $t->timestamps();
            $t->index(['layer_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_caja_comentarios');
    }
};
