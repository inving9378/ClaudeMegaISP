<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item #1609 (de #1608, opción A) — liga el equipo tipo «olt» del mapa con la tabla `olts` del módulo OLTs.
 *
 * `olt_id` nullable, sin FK (no hay borrado en cascada ni restricción: si la OLT se borra, el equipo
 * del mapa queda sin liga resuelta). Sin relleno de datos. Revertir: down() borra la columna.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('mapared_devices', 'olt_id')) {
                $table->unsignedBigInteger('olt_id')->nullable()->after('parent_id')->index();
            }
        });
    }

    public function down(): void
    {
        // No-op a propósito: la columna olt_id la creó y la administra #1608 (2026_11_17_170000_add_olt_id_to_mapared_devices).
        // Esta migración solo la asegura si faltara; deshacerla NO debe borrar la columna de #1608.
    }
};
