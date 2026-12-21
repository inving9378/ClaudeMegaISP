<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-21 — el registro de cada llamada de prueba del Sandbox: por qué falló, la conversación con el
 * proveedor y lo que anotaron Asterisk y el sistema en ese momento. Se guarda al terminar la llamada, porque
 * la conversación solo vive en la memoria de Asterisk. Se borra solo a los 30 días.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cobranza_llamada_registros')) {
            Schema::create('cobranza_llamada_registros', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('llamada_id')->unique();
                $t->string('motivo', 500)->nullable();
                $t->json('datos');
                $t->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cobranza_llamada_registros');
    }
};
