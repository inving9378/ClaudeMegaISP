<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-04 (pedido de Irving) — el Dashboard de Campañas/Blaster pasa a ser de campañas y cada
 * campaña tiene su color.
 *
 * - `color`: lugar 1–8 de la paleta de campañas (el tono exacto lo pone la pantalla, uno para claro
 *   y otro para oscuro). Las campañas que ya existen reciben uno en orden de alta.
 * - Índice (evento, ocurrido_at) en la bitácora de llamadas: el tablero cuenta los intentos por
 *   fecha y sin él barre la tabla completa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cobranza_campanas') && ! Schema::hasColumn('cobranza_campanas', 'color')) {
            Schema::table('cobranza_campanas', function (Blueprint $table) {
                $table->unsignedTinyInteger('color')->nullable()->after('nombre');
            });

            // En orden de alta, los 8 lugares por turno (el que menos se ha usado, como en el alta).
            foreach (DB::table('cobranza_campanas')->orderBy('id')->pluck('id')->values() as $i => $id) {
                DB::table('cobranza_campanas')->where('id', $id)->update(['color' => ($i % 8) + 1]);
            }
        }

        if (Schema::hasTable('cobranza_llamada_eventos') && ! $this->tieneIndice()) {
            Schema::table('cobranza_llamada_eventos', function (Blueprint $table) {
                $table->index(['evento', 'ocurrido_at'], 'cobranza_llamada_eventos_evento_ocurrido_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cobranza_campanas', 'color')) {
            Schema::table('cobranza_campanas', function (Blueprint $table) {
                $table->dropColumn('color');
            });
        }
        if ($this->tieneIndice()) {
            Schema::table('cobranza_llamada_eventos', function (Blueprint $table) {
                $table->dropIndex('cobranza_llamada_eventos_evento_ocurrido_index');
            });
        }
    }

    private function tieneIndice(): bool
    {
        return collect(DB::select('SHOW INDEX FROM cobranza_llamada_eventos'))
            ->contains(fn ($i) => $i->Key_name === 'cobranza_llamada_eventos_evento_ocurrido_index');
    }
};
