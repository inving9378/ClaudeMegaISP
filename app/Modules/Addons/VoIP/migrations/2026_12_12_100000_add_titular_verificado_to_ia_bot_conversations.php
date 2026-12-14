<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 12-dic (decisiones de la auditoría de la asistente de voz): si quien llamó dijo el nombre del
 * titular. Antes se perdía al pasar la llamada a una persona, y la ventana del teléfono mostraba
 * los datos del cliente del número (que se puede falsificar) sin ningún aviso.
 *
 * true = lo dijo (VerificacionTitular), false = el número es de un cliente y no lo dijo,
 * NULL = el número no es de ningún cliente (o es una llamada de antes de esta columna).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ia_bot_conversations') || Schema::hasColumn('ia_bot_conversations', 'titular_verificado')) {
            return;
        }

        Schema::table('ia_bot_conversations', function (Blueprint $table) {
            $table->boolean('titular_verificado')->nullable()->after('customer_email');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ia_bot_conversations') || ! Schema::hasColumn('ia_bot_conversations', 'titular_verificado')) {
            return;
        }

        Schema::table('ia_bot_conversations', function (Blueprint $table) {
            $table->dropColumn('titular_verificado');
        });
    }
};
