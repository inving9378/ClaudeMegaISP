<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM Empresarial — bitácora de avisos comerciales con llave única de dedupe (item #567, épica #554).
 * Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_avisos_log')) {
            Schema::create('crm_avisos_log', function (Blueprint $t) {
                $t->id();
                $t->string('entidad', 40);
                $t->unsignedBigInteger('entidad_id');
                $t->string('aviso', 60);
                $t->unsignedInteger('umbral')->default(0);
                $t->unsignedBigInteger('destinatario_id')->nullable();
                $t->string('canal', 20)->default('interno');
                $t->timestamp('enviado_at')->useCurrent();
                $t->unique(['entidad', 'entidad_id', 'aviso', 'umbral'], 'crm_avisos_dedupe');
            });
        }
    }

    public function down(): void
    {
        // Forward-only: bitácora.
    }
};
