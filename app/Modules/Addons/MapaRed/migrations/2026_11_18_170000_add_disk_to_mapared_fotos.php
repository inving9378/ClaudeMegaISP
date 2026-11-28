<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1732 (F1) — aditiva: en qué disco vive cada foto. Las existentes quedan en 'public' (no se tocan);
 * las subidas nuevas se guardan en 'fotos_privadas'.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_fotos', 'disk')) {
            Schema::table('mapared_fotos', function (Blueprint $table) {
                $table->string('disk', 30)->default('public')->after('thumb_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_fotos', 'disk')) {
            Schema::table('mapared_fotos', function (Blueprint $table) {
                $table->dropColumn('disk');
            });
        }
    }
};
