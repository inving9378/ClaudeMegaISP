<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #1711 (R2): longitud de onda de la lectura (1490 bajada / 1310 subida) y huella perceptual de la foto. Aditiva. */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('talento_work_order_media')) {
            return;
        }
        Schema::table('talento_work_order_media', function (Blueprint $t) {
            if (! Schema::hasColumn('talento_work_order_media', 'longitud_onda_nm')) {
                $t->unsignedSmallInteger('longitud_onda_nm')->nullable();
            }
            if (! Schema::hasColumn('talento_work_order_media', 'foto_hash')) {
                $t->string('foto_hash', 16)->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('talento_work_order_media', function (Blueprint $t) {
            if (Schema::hasColumn('talento_work_order_media', 'foto_hash')) {
                $t->dropIndex(['foto_hash']);
                $t->dropColumn('foto_hash');
            }
            if (Schema::hasColumn('talento_work_order_media', 'longitud_onda_nm')) {
                $t->dropColumn('longitud_onda_nm');
            }
        });
    }
};
