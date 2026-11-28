<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2181 (de #2156 / #2159, opción A) — unidades libres marcadas dentro de un rack.
 * Tabla nueva y aditiva, sin relleno: no toca mapared_devices ni ningún dato existente (rack_u y alto_u
 * siguen vacíos hasta que alguien mueva algo). Una unidad libre NO es un equipo: no sale en inventario.
 *  - rack_id:        mapared_devices.id del rack (referencia blanda).
 *  - unidad_inicial: U donde empieza, contando desde arriba (1 = la de hasta arriba), igual que rack_u.
 *  - cantidad:       cuántas U abarca.
 *  - etiqueta:       texto corto opcional (reservada, ventilación, panel ciego…).
 * Revertir: down() borra solo esta tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_rack_unidades_libres')) {
            Schema::create('mapared_rack_unidades_libres', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('rack_id')->index();
                $table->unsignedSmallInteger('unidad_inicial');
                $table->unsignedSmallInteger('cantidad');
                $table->string('etiqueta', 40)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_rack_unidades_libres');
    }
};
