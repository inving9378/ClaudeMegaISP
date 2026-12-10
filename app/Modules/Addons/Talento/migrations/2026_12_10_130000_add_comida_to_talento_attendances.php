<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 10-dic-2026 (plática de la dirección con David): registro de jornada desde el 1 de enero. Además de la entrada y la
 * salida, la salida y el regreso de comida, que el colaborador marca desde la app. Solo agrega columnas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_attendances')) {
            return;
        }
        Schema::table('talento_attendances', function (Blueprint $t) {
            if (! Schema::hasColumn('talento_attendances', 'comida_inicio_at')) {
                $t->dateTime('comida_inicio_at')->nullable()->after('expected_end_at');
            }
            if (! Schema::hasColumn('talento_attendances', 'comida_fin_at')) {
                $t->dateTime('comida_fin_at')->nullable()->after('comida_inicio_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('talento_attendances', function (Blueprint $t) {
            foreach (['comida_fin_at', 'comida_inicio_at'] as $col) {
                if (Schema::hasColumn('talento_attendances', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
