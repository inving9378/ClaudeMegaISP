<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2177 — colocación de las entradas de una caja. Solo aditiva y sin escribir datos:
 *  - `lado` ('izq'/'der') y `orden` dentro de su columna. Vacíos = como hasta hoy (impares a la izquierda,
 *    pares a la derecha, por número). El número de la entrada (`input`) no cambia.
 *  - `capacidad_entradas` de la caja: solo avisa al pasarse. Vacía = sin aviso.
 */
return new class extends Migration
{
    private const COLUMNAS = [
        'mapared_layers_routes' => ['lado', 'orden'],
        'mapared_layers' => ['capacidad_entradas'],
    ];

    public function up(): void
    {
        Schema::table('mapared_layers_routes', function (Blueprint $t) {
            if (! Schema::hasColumn('mapared_layers_routes', 'lado')) {
                $t->string('lado', 3)->nullable();
            }
            if (! Schema::hasColumn('mapared_layers_routes', 'orden')) {
                $t->unsignedSmallInteger('orden')->nullable();
            }
        });
        Schema::table('mapared_layers', function (Blueprint $t) {
            if (! Schema::hasColumn('mapared_layers', 'capacidad_entradas')) {
                $t->unsignedSmallInteger('capacidad_entradas')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            foreach ($columnas as $c) {
                if (Schema::hasColumn($tabla, $c)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
