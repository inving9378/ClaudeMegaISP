<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM Empresarial — la llave única de dedupe de crm_avisos_log incluye `canal`
 * (item #1793): el aviso interno y el correo externo se registran por separado.
 * No borra filas; solo reemplaza el índice. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_avisos_log')) {
            return;
        }
        $existe = fn (string $n) => DB::select("SHOW INDEX FROM crm_avisos_log WHERE Key_name = ?", [$n]) !== [];
        if (! $existe('crm_avisos_dedupe_canal')) {
            Schema::table('crm_avisos_log', fn ($t) => $t->unique(['entidad', 'entidad_id', 'aviso', 'umbral', 'canal'], 'crm_avisos_dedupe_canal'));
        }
        if ($existe('crm_avisos_dedupe')) {
            Schema::table('crm_avisos_log', fn ($t) => $t->dropUnique('crm_avisos_dedupe'));
        }
    }

    public function down(): void
    {
        // Forward-only.
    }
};
