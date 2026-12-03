<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 3-dic-2026 (jefe de planta externa: «no eliminar, pero que salgan como completadas las tareas y carpetas»): la
 * carpeta que se marcó como completada y quién. La que ya tiene todo cerrado sale completada sola (se calcula; no
 * se guarda). Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_recorridos') || Schema::hasColumn('talento_recorridos', 'completada_at')) {
            return;
        }
        Schema::table('talento_recorridos', function (Blueprint $t) {
            $t->timestamp('completada_at')->nullable()->after('archivada_por');
            $t->unsignedBigInteger('completada_por')->nullable()->after('completada_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('talento_recorridos') && Schema::hasColumn('talento_recorridos', 'completada_at')) {
            Schema::table('talento_recorridos', fn (Blueprint $t) => $t->dropColumn(['completada_at', 'completada_por']));
        }
    }
};
