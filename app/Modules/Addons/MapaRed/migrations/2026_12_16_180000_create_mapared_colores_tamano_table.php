<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #3069 — color de la línea fija de la ruta encendida según el tamaño del cable (número de hilos).
 * Editable en «Catálogos del mapa»; aquí solo van los valores iniciales. Aditiva: el down() quita la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_colores_tamano')) {
            Schema::create('mapared_colores_tamano', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('numero_hilos')->unique();
                $t->string('etiqueta', 40);
                $t->string('color', 7)->nullable(); // nulo = sin color: se pinta gris
                $t->unsignedInteger('orden')->default(0);
                $t->timestamps();
            });
        }
        $ahora = now();
        $iniciales = [
            [288, 'FO288', '#8E24AA'], [96, 'FO96', '#E53935'], [48, 'FO48', '#795548'], [24, 'FO24', '#1E88E5'],
            [12, 'FO12', '#00BCD4'], [4, 'FO4', '#FB8C00'], [2, 'Bifibra', '#EC407A'], [1, 'Unifibra', '#212121'],
        ];
        DB::table('mapared_colores_tamano')->insertOrIgnore(array_map(
            fn ($f, $i) => ['numero_hilos' => $f[0], 'etiqueta' => $f[1], 'color' => $f[2], 'orden' => ($i + 1) * 10, 'created_at' => $ahora, 'updated_at' => $ahora],
            $iniciales, array_keys($iniciales)
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_colores_tamano');
    }
};
