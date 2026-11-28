<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1649 (cajas F-E) — código corto único por caja para su QR. Aditiva y nullable; sin tocar datos existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mapared_layers', 'codigo_qr')) {
            Schema::table('mapared_layers', function (Blueprint $t) {
                $t->string('codigo_qr', 16)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mapared_layers', 'codigo_qr')) {
            Schema::table('mapared_layers', function (Blueprint $t) {
                $t->dropUnique(['codigo_qr']);
                $t->dropColumn('codigo_qr');
            });
        }
    }
};
