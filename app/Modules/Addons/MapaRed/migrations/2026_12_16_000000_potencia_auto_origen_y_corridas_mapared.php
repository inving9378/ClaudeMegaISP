<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3072 — marca de origen/motivo en las capturas de potencia y registro de cada corrida automática. Aditiva; down() la revierte. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_potencia_capturas')) {
            Schema::table('mapared_potencia_capturas', function (Blueprint $t) {
                if (! Schema::hasColumn('mapared_potencia_capturas', 'origen')) {
                    $t->string('origen', 12)->default('manual')->after('tipo'); // manual | automatica
                }
                if (! Schema::hasColumn('mapared_potencia_capturas', 'motivo_sin_dato')) {
                    $t->string('motivo_sin_dato', 60)->nullable()->after('origen');
                }
            });
        }
        if (! Schema::hasTable('mapared_potencia_auto_corridas')) {
            Schema::create('mapared_potencia_auto_corridas', function (Blueprint $t) {
                $t->id();
                $t->timestamp('inicio_at')->nullable();
                $t->timestamp('fin_at')->nullable();
                $t->unsignedInteger('cajas_total')->default(0);
                $t->unsignedInteger('leidas')->default(0);
                $t->unsignedInteger('sin_dato')->default(0);
                $t->unsignedInteger('con_error')->default(0);
                $t->unsignedInteger('omitidas')->default(0);
                $t->unsignedInteger('segundos')->default(0);
                $t->boolean('manual')->default(false);
                $t->string('nota', 120)->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_potencia_auto_corridas');
        if (Schema::hasTable('mapared_potencia_capturas')) {
            Schema::table('mapared_potencia_capturas', function (Blueprint $t) {
                foreach (['motivo_sin_dato', 'origen'] as $c) {
                    if (Schema::hasColumn('mapared_potencia_capturas', $c)) {
                        $t->dropColumn($c);
                    }
                }
            });
        }
    }
};
