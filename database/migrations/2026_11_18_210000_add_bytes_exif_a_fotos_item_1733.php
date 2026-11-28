<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #1733 (F2): peso final, peso original y EXIF de las fotos nuevas. Aditiva e idempotente. */
return new class extends Migration {
    private const TABLAS = ['talento_work_order_media', 'mapared_fotos', 'talento_caja_inspections'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            Schema::table($tabla, function (Blueprint $t) use ($tabla) {
                if (! Schema::hasColumn($tabla, 'bytes')) {
                    $t->unsignedInteger('bytes')->nullable();
                }
                if (! Schema::hasColumn($tabla, 'bytes_original')) {
                    $t->unsignedInteger('bytes_original')->nullable();
                }
                if (! Schema::hasColumn($tabla, 'exif_json')) {
                    $t->json('exif_json')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (Schema::hasTable($tabla)) {
                Schema::table($tabla, function (Blueprint $t) use ($tabla) {
                    foreach (['bytes', 'bytes_original', 'exif_json'] as $c) {
                        if (Schema::hasColumn($tabla, $c)) {
                            $t->dropColumn($c);
                        }
                    }
                });
            }
        }
    }
};
