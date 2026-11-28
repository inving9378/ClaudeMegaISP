<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1438 (M-S8 F1) — asignación hilo → puerto trasero de un equipo del site, con estado
 * planeado|instalado e historial. Aditiva: tablas nuevas, nada existente se toca. down() las borra.
 *  - mapared_asignaciones_hilo: un hilo → un puerto y un puerto → un hilo (únicos).
 *    `entrada_id`/`ruta_connection_id`/`largo_px` ligan la asignación a su entrada y a la ruta
 *    entrada→rejillas→equipo (M-S2/M-S4). Referencias blandas, sin FK real.
 *  - mapared_asignaciones_hilo_historial: append-only, una fila por cambio.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_asignaciones_hilo')) {
            Schema::create('mapared_asignaciones_hilo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->index();         // site
                $table->unsignedBigInteger('entrada_id')->nullable()->index();
                $table->unsignedBigInteger('cable_id')->index();
                $table->unsignedBigInteger('hilo_id')->unique('mapared_asig_hilo_unico');
                $table->unsignedBigInteger('device_port_id')->unique('mapared_asig_puerto_unico');
                $table->unsignedBigInteger('ruta_connection_id')->nullable();
                $table->unsignedInteger('largo_px')->nullable();
                $table->string('estado', 10)->default('planeado');       // planeado|instalado
                $table->unsignedBigInteger('marcada_por')->nullable();
                $table->timestamp('marcada_en')->nullable();
                $table->string('nota', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_asignaciones_hilo_historial')) {
            Schema::create('mapared_asignaciones_hilo_historial', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->index();
                $table->unsignedBigInteger('hilo_id')->index();
                $table->unsignedBigInteger('device_port_id')->nullable()->index();
                $table->string('accion', 20);                             // asignar|desasignar|instalar|planear
                $table->string('estado_antes', 10)->nullable();
                $table->string('estado_despues', 10)->nullable();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('nota', 255)->nullable();
                $table->timestamp('creado_en')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_asignaciones_hilo_historial');
        Schema::dropIfExists('mapared_asignaciones_hilo');
    }
};
