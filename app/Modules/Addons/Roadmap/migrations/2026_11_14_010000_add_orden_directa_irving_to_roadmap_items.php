<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #1413 — marca verificable «orden directa de Irving». Aditiva y reversible. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('roadmap_items', function (Blueprint $t) {
            if (! Schema::hasColumn('roadmap_items', 'orden_directa_irving_at')) {
                $t->timestamp('orden_directa_irving_at')->nullable();
            }
            if (! Schema::hasColumn('roadmap_items', 'orden_directa_por')) {
                $t->string('orden_directa_por', 100)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('roadmap_items', function (Blueprint $t) {
            foreach (['orden_directa_irving_at', 'orden_directa_por'] as $c) {
                if (Schema::hasColumn('roadmap_items', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
