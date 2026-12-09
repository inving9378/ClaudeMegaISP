<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2534 (opción A de #2531) — preferencias del usuario en el mapa de red. Hoy solo el proyecto activo:
 * la carpeta de mapared_proyects donde nace lo que el usuario dibuja si no elige otra.
 * proyecto_activo_id es FK lógica (sin constraint): si la carpeta se borra, se trata como vacío.
 * Aditiva; revertir: down() borra la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mapared_usuario_preferencias')) {
            return;
        }
        Schema::create('mapared_usuario_preferencias', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedBigInteger('proyecto_activo_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mapared_usuario_preferencias');
    }
};
