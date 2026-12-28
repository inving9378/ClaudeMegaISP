<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campaña «Calificación de atención» (25-dic-2026, pedido de Romelio): a las horas elegidas de que un cliente
 * habló con Mostrador, se le llama, se le dice con quién habló y marca del 1 al 5.
 *  - cobranza_campanas.tipo: + 'calificacion'.
 *  - cobranza_campanas.calificacion: {horas, dias_sin_repetir, segundos_minimos}.
 *  - cobranza_campanas.calificacion_hasta: hasta qué momento ya se revisaron las llamadas de Mostrador.
 *  - cobranza_llamadas.encuesta_id: la encuesta de Talento que se responde en esa llamada (sin llave
 *    foránea: es de otro módulo).
 */
return new class extends Migration
{
    private const ANTES = "'cobranza','aviso','anuncio','corte'";

    public function up(): void
    {
        DB::statement('ALTER TABLE cobranza_campanas MODIFY tipo ENUM(' . self::ANTES . ",'calificacion') NOT NULL DEFAULT 'cobranza'");

        if (! Schema::hasColumn('cobranza_campanas', 'calificacion')) {
            Schema::table('cobranza_campanas', function (Blueprint $table) {
                $table->json('calificacion')->nullable();
                $table->timestamp('calificacion_hasta')->nullable();
            });
        }
        if (! Schema::hasColumn('cobranza_llamadas', 'encuesta_id')) {
            Schema::table('cobranza_llamadas', function (Blueprint $table) {
                $table->unsignedBigInteger('encuesta_id')->nullable()->index('cobranza_llamadas_encuesta_id_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cobranza_llamadas', 'encuesta_id')) {
            Schema::table('cobranza_llamadas', function (Blueprint $table) {
                $table->dropIndex('cobranza_llamadas_encuesta_id_index');
                $table->dropColumn('encuesta_id');
            });
        }
        if (Schema::hasColumn('cobranza_campanas', 'calificacion')) {
            Schema::table('cobranza_campanas', function (Blueprint $table) {
                $table->dropColumn(['calificacion', 'calificacion_hasta']);
            });
        }
        // El motivo ya no existe: quedan como «aviso», en pausa para que no llamen con un mensaje a medias.
        DB::table('cobranza_campanas')->where('tipo', 'calificacion')->where('estado', 'activa')->update(['estado' => 'pausada']);
        DB::table('cobranza_campanas')->where('tipo', 'calificacion')->update(['tipo' => 'aviso']);
        DB::statement('ALTER TABLE cobranza_campanas MODIFY tipo ENUM(' . self::ANTES . ") NOT NULL DEFAULT 'cobranza'");
    }
};
