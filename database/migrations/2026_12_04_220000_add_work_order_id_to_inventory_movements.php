<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2375: entrega ligada a orden de trabajo (opcional). */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('inventory_movements', 'work_order_id')) {
            Schema::table('inventory_movements', function (Blueprint $t) {
                $t->unsignedBigInteger('work_order_id')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inventory_movements', 'work_order_id')) {
            Schema::table('inventory_movements', function (Blueprint $t) {
                $t->dropColumn('work_order_id');
            });
        }
    }
};
