<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #3121 (fase 1 de #3098) — municipio de cada zona. La «zona» es la región-zona del mapa (fila de
 * mapared_layers, por id). `municipality_id` es FK lógica a municipalities.id. Solo aditiva, sin backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('mapared_layers', 'municipality_id')) {
            return;
        }

        Schema::table('mapared_layers', function (Blueprint $table) {
            $table->unsignedBigInteger('municipality_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('mapared_layers', 'municipality_id')) {
            return;
        }

        Schema::table('mapared_layers', function (Blueprint $table) {
            $table->dropIndex(['municipality_id']);
            $table->dropColumn('municipality_id');
        });
    }
};
