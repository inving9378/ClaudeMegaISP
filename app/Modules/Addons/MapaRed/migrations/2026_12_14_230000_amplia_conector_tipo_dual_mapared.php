<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #3062 (F2 de #3056) — «sc_apc_dual» mide 11 y la columna era string(10): se amplía a 16 en el puerto instalado
 * y en la plantilla del modelo. Aditiva (solo ensancha); el down() no se estrecha para no truncar datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('mapared_devices_ports', 'conector_tipo')) {
            DB::statement('ALTER TABLE mapared_devices_ports MODIFY conector_tipo VARCHAR(16) NULL');
        }
        if (Schema::hasColumn('mapared_equipo_puerto_plantillas', 'conector_defecto')) {
            DB::statement("ALTER TABLE mapared_equipo_puerto_plantillas MODIFY conector_defecto VARCHAR(16) NOT NULL DEFAULT 'sc_apc'");
        }
    }

    public function down(): void
    {
        // Intencionalmente vacío: estrechar truncaría valores «_dual» ya guardados.
    }
};
