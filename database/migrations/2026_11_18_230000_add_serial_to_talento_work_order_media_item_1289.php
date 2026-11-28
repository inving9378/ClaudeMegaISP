<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Item #1289: la app manda «serial» al subir una evidencia y el servidor lo perdía. Aditiva.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_work_order_media') && ! Schema::hasColumn('talento_work_order_media', 'serial')) {
            Schema::table('talento_work_order_media', function (Blueprint $table) {
                $table->string('serial', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_work_order_media', 'serial')) {
            Schema::table('talento_work_order_media', function (Blueprint $table) {
                $table->dropColumn('serial');
            });
        }
    }
};
