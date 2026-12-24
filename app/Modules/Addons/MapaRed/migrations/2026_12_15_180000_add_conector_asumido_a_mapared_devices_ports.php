<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3055 — marca los puertos cuyo conector_tipo se ASUMIÓ (SC APC por falta de dato) con
 * `mapared:conector-asumir`, para distinguirlos en el mapa de los capturados. Aditiva; respaldo de lo
 * escrito en `mapared_conector_respaldo` (ids y valores) para poder revertir.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_devices_ports', 'conector_asumido')) {
            Schema::table('mapared_devices_ports', function (Blueprint $table) {
                $table->boolean('conector_asumido')->default(false);
            });
        }
        if (! Schema::hasTable('mapared_conector_respaldo')) {
            Schema::create('mapared_conector_respaldo', function (Blueprint $table) {
                $table->id();
                $table->string('lote', 40)->index();
                $table->unsignedBigInteger('port_id')->index();
                $table->string('conector_nuevo', 10);
                $table->boolean('asumido');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_conector_respaldo');
        if (Schema::hasColumn('mapared_devices_ports', 'conector_asumido')) {
            Schema::table('mapared_devices_ports', function (Blueprint $table) {
                $table->dropColumn('conector_asumido');
            });
        }
    }
};
