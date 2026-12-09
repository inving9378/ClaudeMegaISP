<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2463 (Fase 1) — el drop se crea solo al guardar al cliente con nomenclatura. Columnas aditivas sobre
 * `mapared_drops` (#2428): cliente, caja de origen, fila de nomenclatura, marca de revisión del domicilio y lote.
 * `revision` = ok | sin_domicilio | revisar. Sin FKs reales ni backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mapared_drops', function (Blueprint $t) {
            if (! Schema::hasColumn('mapared_drops', 'client_id')) {
                $t->unsignedBigInteger('client_id')->nullable()->after('salida_id');
                $t->index('client_id');
            }
            if (! Schema::hasColumn('mapared_drops', 'caja_layer_id')) {
                $t->unsignedBigInteger('caja_layer_id')->nullable()->after('client_id');
            }
            if (! Schema::hasColumn('mapared_drops', 'nomenclatura_id')) {
                $t->unsignedBigInteger('nomenclatura_id')->nullable()->after('caja_layer_id');
            }
            if (! Schema::hasColumn('mapared_drops', 'revision')) {
                $t->string('revision', 20)->nullable()->after('estado');
            }
            if (! Schema::hasColumn('mapared_drops', 'origen')) {
                $t->string('origen', 20)->nullable()->after('revision');
            }
            if (! Schema::hasColumn('mapared_drops', 'lote')) {
                $t->string('lote', 40)->nullable()->after('origen');
                $t->index('lote');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mapared_drops', function (Blueprint $t) {
            foreach (['client_id', 'lote'] as $c) {
                if (Schema::hasColumn('mapared_drops', $c)) {
                    $t->dropIndex([$c]);
                }
            }
            foreach (['client_id', 'caja_layer_id', 'nomenclatura_id', 'revision', 'origen', 'lote'] as $c) {
                if (Schema::hasColumn('mapared_drops', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
