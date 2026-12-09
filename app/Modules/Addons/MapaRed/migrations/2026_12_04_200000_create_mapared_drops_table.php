<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop A1 (item #2428, de #2425) — tabla nueva y aditiva `mapared_drops`.
 *
 * Un drop es el cable de acometida: origen (enlace de servicio y/o salida de caja) → punto final
 * propio (copia editable de client_main_information.geo_data al dar de alta). `longitud_m` se calcula
 * en línea recta (haversine) en la app. Sin FKs reales (misma convención que el resto de mapared_*) y
 * sin backfill. NO unifica aún las 3 representaciones existentes: solo las enlaza.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_drops')) {
            return;
        }

        Schema::create('mapared_drops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('enlace_servicio_id')->nullable();
            $table->unsignedBigInteger('salida_id')->nullable();
            $table->decimal('lat_origen', 10, 7)->nullable();
            $table->decimal('lng_origen', 10, 7)->nullable();
            $table->decimal('lat_fin', 10, 7)->nullable();
            $table->decimal('lng_fin', 10, 7)->nullable();
            $table->decimal('longitud_m', 10, 2)->nullable();
            $table->string('estado', 20)->default('activo');
            $table->timestamps();

            $table->index('enlace_servicio_id');
            $table->index('salida_id');
            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_drops');
    }
};
