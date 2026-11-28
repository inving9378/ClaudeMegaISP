<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #1397 (M-S1) — Información del site: estado, tipo, dirección y medidas del cuarto de equipos.
 * Tabla propia (una fila por site, solo si se guardó la ficha) y no columnas en mapared_layers, que es
 * compartida por todos los tipos de elemento; un site sin fila se lee con los valores por defecto.
 * La latitud/longitud siguen siendo las del marcador (mapared_layers.coords/lat/lng).
 * mapared_tipos_site: lista administrable, con valores iniciales genéricos.
 * Revertir: down() borra ambas tablas; nada más depende de ellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_site_info')) {
            Schema::create('mapared_site_info', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('layer_id')->unique();
                $table->string('estado', 20)->default('activo');
                $table->unsignedBigInteger('tipo_id')->nullable();
                $table->string('direccion', 255)->nullable();
                $table->decimal('largo_m', 8, 2)->nullable();
                $table->decimal('ancho_m', 8, 2)->nullable();
                $table->decimal('holgura_m', 6, 2)->default(1);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('mapared_tipos_site')) {
            Schema::create('mapared_tipos_site', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 60)->unique();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });
            $now = now();
            foreach (['Nodo', 'Cuarto de equipos', 'Punto de presencia', 'Torre', 'Otro'] as $n) {
                DB::table('mapared_tipos_site')->insert(['nombre' => $n, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_site_info');
        Schema::dropIfExists('mapared_tipos_site');
    }
};
