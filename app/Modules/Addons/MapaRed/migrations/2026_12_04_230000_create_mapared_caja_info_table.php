<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2410 (F2a de #2387) — ficha de una caja de empalme (layer junction_box): estado, dirección de
 * referencia, montaje, poste, altura, modelo, fecha de instalación, responsable y notas.
 * Tabla propia, una fila por layer (como mapared_site_info); sin fila = valores por defecto.
 * modelo_id es FK lógica a mapared_tipo_caja (sin constraint). Revertir: down() borra la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_caja_info')) {
            return;
        }
        Schema::create('mapared_caja_info', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('layer_id')->unique();
            $table->string('estado', 20)->default('activa');
            $table->string('direccion_referencia', 255)->nullable();
            $table->string('montaje', 20)->nullable();
            $table->string('poste', 60)->nullable();
            $table->decimal('altura_m', 6, 2)->nullable();
            $table->unsignedBigInteger('modelo_id')->nullable();
            $table->date('fecha_instalacion')->nullable();
            $table->string('responsable', 120)->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_caja_info');
    }
};
