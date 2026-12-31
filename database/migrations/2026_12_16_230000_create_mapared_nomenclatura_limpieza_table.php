<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #3128 — registro por lote de la limpieza de nomenclatura (antes/después para deshacer). Aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_nomenclatura_limpieza')) {
            return;
        }
        Schema::create('mapared_nomenclatura_limpieza', function (Blueprint $t) {
            $t->id();
            $t->string('lote', 40)->index();
            $t->string('tabla', 64);
            $t->unsignedBigInteger('fila_id');
            $t->string('columna', 64);
            $t->longText('antes')->nullable();
            $t->longText('despues')->nullable();
            $t->timestamp('revertido_at')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_nomenclatura_limpieza');
    }
};
