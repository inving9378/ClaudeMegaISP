<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1660 — revisión de las mediciones de potencia: el supervisor marca una medición como dudosa SIN borrarla (quién,
 * cuándo y por qué) y el técnico corrige las suyas (cuándo; el antes/después va en mapared_historial). Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_mediciones_potencia', function (Blueprint $t) {
            if (! Schema::hasColumn('mapared_mediciones_potencia', 'dudosa')) {
                $t->boolean('dudosa')->default(false);
            }
            if (! Schema::hasColumn('mapared_mediciones_potencia', 'dudosa_por')) {
                $t->unsignedBigInteger('dudosa_por')->nullable();
            }
            if (! Schema::hasColumn('mapared_mediciones_potencia', 'dudosa_at')) {
                $t->timestamp('dudosa_at')->nullable();
            }
            if (! Schema::hasColumn('mapared_mediciones_potencia', 'dudosa_motivo')) {
                $t->string('dudosa_motivo', 255)->nullable();
            }
            if (! Schema::hasColumn('mapared_mediciones_potencia', 'corregida_at')) {
                $t->timestamp('corregida_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_mediciones_potencia', function (Blueprint $t) {
            foreach (['dudosa', 'dudosa_por', 'dudosa_at', 'dudosa_motivo', 'corregida_at'] as $c) {
                if (Schema::hasColumn('mapared_mediciones_potencia', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
