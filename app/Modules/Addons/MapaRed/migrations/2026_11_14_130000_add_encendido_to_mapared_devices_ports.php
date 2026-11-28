<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1582 (F3 de #1565) — lámpara de encendido del puerto de la placa: apagado (gris) por defecto,
 * encendido (amarillo). Aditiva: una columna booleana; no toca `estado` ni `connected`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_devices_ports', 'encendido')) {
            Schema::table('mapared_devices_ports', function (Blueprint $table) {
                $table->boolean('encendido')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_devices_ports', 'encendido')) {
            Schema::table('mapared_devices_ports', function (Blueprint $table) {
                $table->dropColumn('encendido');
            });
        }
    }
};
