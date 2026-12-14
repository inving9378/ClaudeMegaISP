<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 12-dic (decisiones de la auditoría de la asistente de voz): la llamada nace «en curso»
 * (in_progress) y al terminar queda completed / transferred / failed. Antes nacía como completed
 * y, si algo fallaba a media llamada, se quedaba así, sin fin ni transferencia.
 *
 * Solo agrega un valor al final del ENUM (MySQL lo hace sin copiar la tabla); no cambia filas.
 */
return new class extends Migration
{
    private const CON = "ENUM('completed','transferred','failed','timeout','in_progress') NOT NULL DEFAULT 'completed'";
    private const SIN = "ENUM('completed','transferred','failed','timeout') NOT NULL DEFAULT 'completed'";

    private function tipoActual(): ?string
    {
        if (! Schema::hasTable('ia_bot_conversations') || DB::connection()->getDriverName() !== 'mysql') {
            return null;
        }
        $columna = DB::selectOne("SHOW COLUMNS FROM ia_bot_conversations WHERE Field = 'status'");

        return $columna ? (string) $columna->Type : null;
    }

    public function up(): void
    {
        $tipo = $this->tipoActual();
        if ($tipo === null || str_contains($tipo, "'in_progress'")) {
            return;
        }

        DB::statement('ALTER TABLE ia_bot_conversations MODIFY status ' . self::CON);
    }

    public function down(): void
    {
        $tipo = $this->tipoActual();
        if ($tipo === null || ! str_contains($tipo, "'in_progress'")) {
            return;
        }

        // Una llamada que quedó «en curso» no se puede guardar con el ENUM viejo: cuenta como fallida.
        DB::table('ia_bot_conversations')->where('status', 'in_progress')->update(['status' => 'failed']);
        DB::statement('ALTER TABLE ia_bot_conversations MODIFY status ' . self::SIN);
    }
};
