<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3149 — lo que se contestó sobre el drop en una orden: retiro del anterior (cambio de domicilio) o reconexión. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_drop_orden_respuestas')) {
            return;
        }
        Schema::create('mapared_drop_orden_respuestas', function (Blueprint $table) {
            $table->id();
            $table->string('origen', 16); // task | work_order
            $table->unsignedBigInteger('orden_id');
            $table->string('pregunta', 24); // retiro_anterior | reconexion
            $table->string('respuesta', 16);
            $table->unsignedBigInteger('drop_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('aplicado_at')->nullable();
            $table->timestamps();
            $table->unique(['origen', 'orden_id', 'pregunta'], 'mr_drop_orden_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_drop_orden_respuestas');
    }
};
