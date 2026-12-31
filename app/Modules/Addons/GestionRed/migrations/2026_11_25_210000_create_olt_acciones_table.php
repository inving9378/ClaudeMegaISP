<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #2074 — bitácora y cola de acciones sobre ONUs. Solo agrega una tabla. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('olt_acciones')) {
            return;
        }

        Schema::create('olt_acciones', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30);
            // Sin llave foránea: la sincronización borra y recrea ONUs y la bitácora debe quedar.
            $table->unsignedBigInteger('onu_id')->nullable()->index();
            $table->unsignedBigInteger('olt_id')->nullable()->index();
            $table->string('numero_serie', 64)->nullable();
            $table->longText('parametros')->nullable();
            $table->string('estado', 20)->index();
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->text('mensaje')->nullable();
            $table->unsignedBigInteger('solicitada_por')->nullable()->index();
            $table->timestamp('ejecutada_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_acciones');
    }
};
