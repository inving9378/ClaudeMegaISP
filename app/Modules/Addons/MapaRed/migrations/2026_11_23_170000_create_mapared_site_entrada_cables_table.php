<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1976 — tabla puente entrada↔cable: una entrada del site puede tener varios cables. Solo aditiva:
 * `mapared_site_entradas.cable_id` se conserva. Un cable solo puede estar en una entrada por site.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_site_entrada_cables')) {
            return;
        }
        Schema::create('mapared_site_entrada_cables', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('layer_id');                  // site
            $table->unsignedBigInteger('entrada_id')->index();
            $table->unsignedBigInteger('cable_id')->index();
            $table->unsignedInteger('orden')->default(1);
            $table->timestamps();
            $table->unique(['layer_id', 'cable_id'], 'mapared_entrada_cable_unico_site');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_site_entrada_cables');
    }
};
