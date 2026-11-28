<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1332 (Fase B de #1330) — el cuarto de cada site: tamaño en el lienzo y su escala real.
 * Tabla propia y no el JSON del site, porque el formulario «Información» reescribe ese JSON.
 *  - ancho_px / alto_px: tamaño del cuarto en el lienzo (esquina superior izquierda en la orilla mínima).
 *  - metros_por_px: escala, a partir del ancho real en metros que se pide al crearlo (null = sin escala).
 *  - holgura_m: holgura de cable del cuarto, 1 m por defecto (Fase C la usa para la longitud).
 * Revertir: down() borra la tabla; nada más depende de ella.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_cuartos')) {
            return;
        }
        Schema::create('mapared_cuartos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('layer_id')->unique();
            $table->unsignedInteger('ancho_px');
            $table->unsignedInteger('alto_px');
            $table->decimal('metros_por_px', 10, 6)->nullable();
            $table->decimal('holgura_m', 6, 2)->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_cuartos');
    }
};
