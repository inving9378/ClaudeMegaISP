<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 30-nov-2026 (Irving): cada vez que un técnico intenta cerrar una orden que pide la potencia, lo que leyó la ONU
 * (PotenciaOnuService). Solo agrega una tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('talento_orden_potencia_onu')) {
            return;
        }
        Schema::create('talento_orden_potencia_onu', function (Blueprint $t) {
            $t->id();
            $t->string('origen', 20);                       // task | work_order
            $t->unsignedBigInteger('orden_id');
            $t->unsignedBigInteger('user_id')->nullable();  // quién intentó cerrar
            $t->unsignedBigInteger('olt_onu_id')->nullable();
            $t->decimal('dbm', 6, 2)->nullable();           // lo que recibe la ONU (1490 nm)
            $t->decimal('limite_dbm', 6, 2)->nullable();    // el límite con que se comparó
            $t->string('resultado', 20);                    // ok | fuera | sin_verificar
            $t->string('motivo', 255)->nullable();          // por qué no se pudo verificar
            $t->timestamp('created_at')->nullable();
            $t->index(['origen', 'orden_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_orden_potencia_onu');
    }
};
