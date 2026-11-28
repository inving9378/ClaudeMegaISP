<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1608 (aprobado por Irving, 17-nov) — liga OPCIONAL de un equipo OLT del mapa con su OLT del módulo OLTs.
 * Aditiva y nullable: no toca datos existentes; la liga se pone a mano (o por sugerencia con confirmación),
 * nunca automática. Sin llave foránea: el mapa lee la OLT a través de la capa FuenteDatosOlt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_devices', 'olt_id')) {
            Schema::table('mapared_devices', function (Blueprint $t) {
                $t->unsignedBigInteger('olt_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_devices', 'olt_id')) {
            Schema::table('mapared_devices', function (Blueprint $t) {
                $t->dropIndex(['olt_id']);
                $t->dropColumn('olt_id');
            });
        }
    }
};
