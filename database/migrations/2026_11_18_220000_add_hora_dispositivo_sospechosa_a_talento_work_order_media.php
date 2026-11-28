<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #1734 (F3): marca de hora de captura del teléfono absurda (futuro / diferencia grande). Aditiva. */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('talento_work_order_media') || Schema::hasColumn('talento_work_order_media', 'hora_dispositivo_sospechosa')) {
            return;
        }
        Schema::table('talento_work_order_media', function (Blueprint $t) {
            $t->boolean('hora_dispositivo_sospechosa')->default(false);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_work_order_media', 'hora_dispositivo_sospechosa')) {
            Schema::table('talento_work_order_media', fn (Blueprint $t) => $t->dropColumn('hora_dispositivo_sospechosa'));
        }
    }
};
