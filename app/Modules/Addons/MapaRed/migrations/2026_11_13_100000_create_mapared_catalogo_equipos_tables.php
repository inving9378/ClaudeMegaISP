<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1399 (M-S3) — catálogo de equipos del Mapa de Red: marcas, modelos y plantilla de puertos,
 * más las columnas de cada puerto instalado (conector, transceiver, estado, vista y posición).
 * Todo aditivo y nullable: los equipos y conexiones existentes no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mapared_equipo_marcas')) {
            Schema::create('mapared_equipo_marcas', function (Blueprint $table) {
                $table->id();
                $table->string('nombre');
                $table->string('logo')->nullable();
                $table->boolean('activa')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_equipo_modelos')) {
            Schema::create('mapared_equipo_modelos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('marca_id')->nullable()->index();
                $table->string('tipo', 30)->index();
                $table->string('nombre');
                $table->unsignedTinyInteger('alto_u')->default(1);
                $table->string('imagen_frontal')->nullable();
                $table->string('imagen_trasera')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mapared_equipo_puerto_plantillas')) {
            Schema::create('mapared_equipo_puerto_plantillas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('modelo_id')->index();
                $table->string('grupo', 30);
                $table->unsignedSmallInteger('cantidad');
                $table->unsignedTinyInteger('fila')->default(1);
                $table->string('vista', 10)->default('frente');
                $table->decimal('pos_x', 6, 2)->default(0);
                $table->decimal('pos_y', 6, 2)->default(0);
                $table->decimal('separacion', 6, 2)->default(4);
                $table->unsignedSmallInteger('numeracion_inicio')->default(1);
                $table->string('conector_defecto', 10)->default('sc_apc');
                $table->timestamps();
            });
        }

        Schema::table('mapared_devices_ports', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_devices_ports', 'conector_tipo')) {
                $table->string('conector_tipo', 10)->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'transceiver')) {
                $table->string('transceiver')->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'estado')) {
                $table->string('estado', 20)->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'vista')) {
                $table->string('vista', 10)->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'pos_x')) {
                $table->decimal('pos_x', 6, 2)->nullable();
            }
            if (! Schema::hasColumn('mapared_devices_ports', 'pos_y')) {
                $table->decimal('pos_y', 6, 2)->nullable();
            }
        });

        Schema::table('mapared_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_devices', 'modelo_id')) {
                $table->unsignedBigInteger('modelo_id')->nullable()->after('capacidad_u');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_devices', function (Blueprint $table) {
            if (Schema::hasColumn('mapared_devices', 'modelo_id')) {
                $table->dropColumn('modelo_id');
            }
        });
        Schema::table('mapared_devices_ports', function (Blueprint $table) {
            foreach (['pos_y', 'pos_x', 'vista', 'estado', 'transceiver', 'conector_tipo'] as $c) {
                if (Schema::hasColumn('mapared_devices_ports', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('mapared_equipo_puerto_plantillas');
        Schema::dropIfExists('mapared_equipo_modelos');
        Schema::dropIfExists('mapared_equipo_marcas');
    }
};
