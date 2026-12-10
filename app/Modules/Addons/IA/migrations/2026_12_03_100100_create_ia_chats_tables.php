<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial central de chats de las IAs (pedido de Irving, 2026-12-03): todas las que conversan
 * (JARVIS, María, WhatsApp, agente de ventas, agente de Marketing, chat de Asistente IA) dejan
 * aquí cada plática, para ver en un solo lugar qué habló cada una. Las tablas de cada módulo
 * siguen igual: esto es la copia para consultar y para aprender.
 *
 * origen_tipo + origen_id apuntan al registro original (sin llaves foráneas: viven en otros
 * módulos que pueden no estar instalados). origen_mensaje_id evita duplicar un mensaje que
 * llega por dos caminos (el servicio de la IA y el observador de WhatsApp).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ia_chats')) {
            Schema::create('ia_chats', function (Blueprint $table) {
                $table->id();
                $table->string('origen_tipo', 30);
                $table->string('origen_id', 64);
                $table->unsignedBigInteger('ia_hija_id')->nullable()->index();
                $table->string('clave', 80)->nullable();
                $table->enum('canal', ['chat_interno', 'whatsapp', 'voz', 'chat_ia'])->index();
                $table->enum('contacto_tipo', ['usuario', 'cliente', 'prospecto', 'desconocido'])->default('desconocido');
                $table->unsignedBigInteger('contacto_id')->nullable();
                $table->string('contacto_nombre', 190)->nullable();
                $table->string('contacto_telefono', 40)->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('titulo', 190)->nullable();
                $table->string('resumen', 500)->nullable();
                $table->enum('estado', ['abierto', 'cerrado', 'transferido'])->default('abierto');
                $table->unsignedInteger('mensajes_count')->default(0);
                $table->timestamp('inicio_at')->nullable();
                $table->timestamp('ultimo_at')->nullable()->index();
                $table->timestamp('aprendizaje_at')->nullable();
                $table->timestamps();

                $table->unique(['origen_tipo', 'origen_id']);
                $table->index(['contacto_tipo', 'contacto_id']);
            });
        }

        if (!Schema::hasTable('ia_chat_mensajes')) {
            Schema::create('ia_chat_mensajes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ia_chat_id');
                $table->enum('rol', ['cliente', 'usuario', 'ia', 'persona', 'herramienta', 'sistema']);
                $table->text('contenido');
                $table->json('meta')->nullable();
                $table->string('origen_mensaje_id', 80)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['ia_chat_id', 'id']);
                $table->unique(['ia_chat_id', 'origen_mensaje_id']);
                $table->foreign('ia_chat_id')->references('id')->on('ia_chats')->cascadeOnDelete();
            });
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE ia_chat_mensajes ADD FULLTEXT ia_chat_mensajes_busqueda (contenido)');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_chat_mensajes');
        Schema::dropIfExists('ia_chats');
    }
};
