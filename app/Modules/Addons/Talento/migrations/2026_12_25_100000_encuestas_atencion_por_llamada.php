<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calificación por llamada (25-dic-2026, pedido de Romelio): además de las encuestas de los tickets, una
 * campaña «Calificación de atención» le llama al cliente que habló con Mostrador y le pide marcar del 1 al 5.
 * Esas encuestas no tienen ticket: tienen la llamada que se califica.
 *  - ticket_id pasa a poder ir vacío (sigue siendo único).
 *  - llamada_id: el linkedid de la llamada en la central; único, para no calificar dos veces la misma.
 *  - atendida_at: cuándo habló el cliente con la persona.
 * Ver CalificacionLlamadasService (Talento) y CalificacionAtencion (Campañas).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE talento_encuestas_atencion MODIFY ticket_id BIGINT UNSIGNED NULL');

        if (! Schema::hasColumn('talento_encuestas_atencion', 'llamada_id')) {
            Schema::table('talento_encuestas_atencion', function (Blueprint $table) {
                $table->string('llamada_id', 150)->nullable()->unique('talento_enc_atencion_llamada_unique')->after('ticket_id');
                $table->timestamp('atendida_at')->nullable()->after('llamada_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_encuestas_atencion', 'llamada_id')) {
            // Sin su llamada, una encuesta sin ticket ya no dice qué se calificó y no cabe en la columna de antes.
            DB::table('talento_encuestas_atencion')->whereNull('ticket_id')->delete();
            Schema::table('talento_encuestas_atencion', function (Blueprint $table) {
                $table->dropUnique('talento_enc_atencion_llamada_unique');
                $table->dropColumn(['llamada_id', 'atendida_at']);
            });
        }
        DB::statement('ALTER TABLE talento_encuestas_atencion MODIFY ticket_id BIGINT UNSIGNED NOT NULL');
    }
};
