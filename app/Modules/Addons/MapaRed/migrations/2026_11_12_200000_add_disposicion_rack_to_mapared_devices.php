<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1331 (Fase A de #1330) — disposición de los equipos dentro del rack, en unidades (U).
 *
 * Tres columnas nuevas, todas nullable y sin relleno: mientras sean null la pantalla calcula
 * los valores por defecto (orden actual por tipo, alturas por tipo, 42U por rack) y el primer
 * «Guardar» de «Editar disposición» los persiste.
 *  - rack_u:      U inicial del equipo, contando desde arriba (1 = la de hasta arriba).
 *  - alto_u:      cuántas U ocupa el equipo.
 *  - capacidad_u: solo en racks, cuántas U tiene (42 por defecto, config mapared.disposicion).
 *
 * Revertir: down() borra las tres columnas; no se modifica ningún dato existente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_devices', 'rack_u')) {
                $table->unsignedSmallInteger('rack_u')->nullable()->after('parent_id');
            }
            if (! Schema::hasColumn('mapared_devices', 'alto_u')) {
                $table->unsignedTinyInteger('alto_u')->nullable()->after('rack_u');
            }
            if (! Schema::hasColumn('mapared_devices', 'capacidad_u')) {
                $table->unsignedSmallInteger('capacidad_u')->nullable()->after('alto_u');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_devices', function (Blueprint $table) {
            foreach (['capacidad_u', 'alto_u', 'rack_u'] as $columna) {
                if (Schema::hasColumn('mapared_devices', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
    }
};
