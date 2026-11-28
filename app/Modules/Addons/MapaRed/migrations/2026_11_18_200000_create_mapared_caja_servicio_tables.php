<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1696 (Caja de servicio · S1) — tablas ADITIVAS del modelo de la caja. Decisión de Irving (S0, P1/P2 = A):
 * mapared_fibers es la fuente única de hilos y se reutilizan marcadores, mapared_devices ('charole', 'splitter',
 * 'client', 'drop') y mapared_fibers_cut. Aquí solo se agrega lo que no existía: entradas de la caja, estado de cada
 * hilo dentro de ella y las salidas de cada splitter. Sin FK (convención del módulo); nada se borra ni se migra.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_caja_entradas')) {
            Schema::create('mapared_caja_entradas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layer_id')->index();           // caja (mapared_layers, marker)
                $t->string('lado', 3);                                 // izq | der
                $t->unsignedTinyInteger('posicion')->default(1);
                $t->unsignedBigInteger('ruta_id')->nullable()->index(); // troncal asociada (mapared_layers, route)
                $t->timestamps();
                $t->unique(['layer_id', 'lado', 'posicion'], 'caja_entrada_pos_unica');
            });
        }

        if (! Schema::hasTable('mapared_caja_hilos')) {
            Schema::create('mapared_caja_hilos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layer_id')->index();
                $t->unsignedBigInteger('entrada_id')->index();
                $t->unsignedBigInteger('fiber_id')->index();            // mapared_fibers.id
                $t->string('estado', 10)->default('linea');             // linea | fusion | corte | split
                $t->decimal('perdida_db', 6, 2)->default(0);
                $t->unsignedBigInteger('destino_entrada_id')->nullable();
                $t->unsignedBigInteger('destino_fiber_id')->nullable(); // buffer e hilo de destino (mapared_fibers.id)
                $t->boolean('servicio')->default(false);
                $t->unsignedBigInteger('charola_id')->nullable()->index(); // mapared_devices (type charole)
                $t->timestamps();
                $t->unique(['entrada_id', 'fiber_id'], 'caja_hilo_unico');
            });
        }

        if (! Schema::hasTable('mapared_caja_salidas')) {
            Schema::create('mapared_caja_salidas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('layer_id')->index();
                $t->unsignedBigInteger('splitter_id')->index();         // mapared_devices (type splitter)
                $t->unsignedSmallInteger('salida');
                $t->string('estado', 10)->default('libre');             // libre | drop | reservada | a_troncal | cascada
                $t->unsignedBigInteger('cliente_id')->nullable()->index(); // client_main_information.id
                $t->unsignedBigInteger('drop_id')->nullable();          // mapared_devices (type drop)
                $t->unsignedBigInteger('destino_fiber_id')->nullable(); // a_troncal: hilo de otra troncal
                $t->unsignedBigInteger('hijo_splitter_id')->nullable(); // cascada: splitter hijo
                $t->string('nota', 255)->nullable();
                $t->timestamps();
                $t->unique(['splitter_id', 'salida'], 'caja_salida_unica');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_caja_salidas');
        Schema::dropIfExists('mapared_caja_hilos');
        Schema::dropIfExists('mapared_caja_entradas');
    }
};
