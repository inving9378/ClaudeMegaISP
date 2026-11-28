<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1398 (M-S2 del rediseño del site) — entradas de fibra, rejillas (canalización) y rutas de cable.
 * Tablas nuevas y aditivas; ninguna tabla existente se toca. Revertir: down() las borra.
 *  - mapared_site_entradas: por dónde llega la fibra al site (lado + posición sobre ese lado).
 *  - mapared_rejillas: trazo ortogonal (lista de puntos) y ancho de cada rejilla.
 *  - mapared_rutas_rejilla: ruta persistida de un cable (rejillas recorridas y largo) para M-S4/M-S6.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_site_entradas')) {
            Schema::create('mapared_site_entradas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->index();
                $table->string('nombre', 40);
                $table->string('lado', 10)->default('izquierda'); // izquierda|derecha|arriba|abajo
                $table->unsignedInteger('posicion')->default(0);   // px desde el inicio de ese lado
                $table->string('tipo', 10)->default('troncal');    // troncal|ducto
                $table->unsignedBigInteger('cable_id')->nullable(); // mapared_cables.id (referencia blanda)
                $table->text('notas')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_rejillas')) {
            Schema::create('mapared_rejillas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->index();
                $table->string('nombre', 60);
                $table->json('puntos');                              // [{x,y},...] ortogonales
                $table->unsignedInteger('ancho_px')->default(40);
                $table->unsignedInteger('capacidad')->nullable();
                $table->text('notas')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_rutas_rejilla')) {
            Schema::create('mapared_rutas_rejilla', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->index();
                $table->unsignedBigInteger('connection_id')->unique();
                $table->json('desde');                               // {x,y} salida bajo el puerto
                $table->json('hasta');                               // {x,y} llegada bajo el puerto
                $table->json('rejillas')->nullable();                // ids recorridos, en orden
                $table->json('puntos')->nullable();                  // polilínea resultante
                $table->unsignedInteger('largo_px')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_rutas_rejilla');
        Schema::dropIfExists('mapared_rejillas');
        Schema::dropIfExists('mapared_site_entradas');
    }
};
