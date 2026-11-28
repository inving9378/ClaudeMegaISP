<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1656 (luz F7) — mediciones de potencia del técnico ligadas a caja/puerto. Aditiva; sin FKs duras a las
 * tablas viejas del mapa (solo índices).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_mediciones_potencia')) {
            return;
        }
        Schema::create('mapared_mediciones_potencia', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('layer_id');
            $t->unsignedBigInteger('puerto_id')->nullable();
            $t->decimal('dbm', 6, 2);
            $t->unsignedSmallInteger('longitud_onda');
            $t->string('origen', 16)->default('web');
            $t->unsignedBigInteger('orden_id')->nullable();
            $t->string('nota', 255)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('medido_at')->nullable();
            $t->timestamps();
            $t->index('layer_id');
            $t->index('puerto_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_mediciones_potencia');
    }
};
