<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3232 — tipo de caja del comentario (servicio o empalme). Las filas previas son de caja de servicio. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('mapared_caja_comentarios', 'caja_tipo')) {
            return;
        }
        Schema::table('mapared_caja_comentarios', function (Blueprint $t) {
            $t->string('caja_tipo', 20)->default('service_box')->after('layer_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_caja_comentarios', 'caja_tipo')) {
            Schema::table('mapared_caja_comentarios', fn (Blueprint $t) => $t->dropColumn('caja_tipo'));
        }
    }
};
