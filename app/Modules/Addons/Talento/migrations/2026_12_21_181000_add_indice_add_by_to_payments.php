<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índice de pagos por quien los capturó y cuándo (21-dic-2026). Sin él, «Rendimiento de Mostrador», «Mi progreso» y
 * «Mi equipo» recorrían la tabla completa (142 mil pagos, unos 2 s por consulta). Solo agrega un índice: ningún
 * dato cambia y se puede seguir cobrando mientras se crea (LOCK=NONE).
 */
return new class extends Migration
{
    private const INDICE = 'idx_payments_add_by_created_at';

    public function up(): void
    {
        if (! Schema::hasTable('payments') || $this->existe()) {
            return;
        }
        DB::statement('ALTER TABLE payments ADD INDEX ' . self::INDICE . ' (add_by, created_at), ALGORITHM=INPLACE, LOCK=NONE');
    }

    public function down(): void
    {
        if (Schema::hasTable('payments') && $this->existe()) {
            DB::statement('ALTER TABLE payments DROP INDEX ' . self::INDICE);
        }
    }

    private function existe(): bool
    {
        return DB::select('SHOW INDEX FROM payments WHERE Key_name = ?', [self::INDICE]) !== [];
    }
};
