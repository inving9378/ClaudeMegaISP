<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #1712 (R3/F2): costo medido por foto de la revisión de evidencia con IA de visión.
 * Aditiva. NO guarda texto leído (nombre, dirección): solo costo, tokens y resultado de la comparación.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_evidencia_ia_usos')) {
            Schema::create('talento_evidencia_ia_usos', function (Blueprint $t) {
                $t->id();
                $t->string('mes', 7);                       // YYYY-MM, para sumar contra el tope
                $t->string('origen', 12)->nullable();
                $t->unsignedBigInteger('orden_id')->nullable();
                $t->unsignedBigInteger('media_id')->nullable();
                $t->string('tipo', 30);                     // foto | tope_alcanzado
                $t->string('modelo', 80)->nullable();
                $t->unsignedInteger('tokens_input')->default(0);
                $t->unsignedInteger('tokens_output')->default(0);
                $t->decimal('costo_usd', 10, 6)->default(0);
                $t->timestamp('created_at')->useCurrent();
                $t->index(['mes', 'tipo'], 'teiu_mes_tipo_idx');
                $t->index(['origen', 'orden_id', 'media_id'], 'teiu_orden_media_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_evidencia_ia_usos');
    }
};
