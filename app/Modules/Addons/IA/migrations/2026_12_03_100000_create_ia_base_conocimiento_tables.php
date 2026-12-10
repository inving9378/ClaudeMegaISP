<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IA padre + Base de conocimiento + IAs hijas (pedido de Irving, 2026-12-03).
 *
 * - ia_padre: una sola fila con lo que todas las hijas comparten (quién es Meganet, reglas, tono).
 * - ia_conocimiento: fichas por tema con nivel (publico < clientes < interno < confidencial).
 *   Cada hija ve solo hasta su nivel: lo que una IA tiene en su contexto, un cliente se lo
 *   puede sacar con preguntas, así que lo confidencial nunca le llega a WhatsApp ni a María.
 * - ia_hijas: cada IA del sistema, con su personalidad, nivel, proveedor y modelo.
 * - ia_hija_secciones: qué hija atiende cada sección (clave de config('ia_modulos')). Una
 *   sección sin hija no funciona (decisión de Irving).
 * - ia_sugerencias: lo que se aprende de los chats; lo que viene del personal entra solo,
 *   lo que dice un cliente espera a que alguien lo apruebe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ia_padre')) {
            Schema::create('ia_padre', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 120);
                $table->text('identidad')->nullable();
                $table->text('reglas')->nullable();
                $table->text('tono')->nullable();
                $table->boolean('aprendizaje_automatico')->default(true);
                $table->unsignedSmallInteger('max_chats_por_hora')->default(30);
                $table->unsignedInteger('max_caracteres_conocimiento')->default(6000);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ia_conocimiento')) {
            Schema::create('ia_conocimiento', function (Blueprint $table) {
                $table->id();
                $table->string('tema', 80)->index();
                $table->string('titulo', 190);
                $table->mediumText('contenido');
                $table->string('palabras', 500)->nullable();
                $table->enum('nivel', ['publico', 'clientes', 'interno', 'confidencial'])->default('interno')->index();
                $table->boolean('siempre')->default(false);
                $table->boolean('activo')->default(true)->index();
                $table->enum('origen', ['fabrica', 'manual', 'entrenamiento', 'aprendido', 'documentacion'])->default('manual');
                $table->string('fuente', 190)->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE ia_conocimiento ADD FULLTEXT ia_conocimiento_busqueda (titulo, contenido, palabras)');
            }
        }

        if (!Schema::hasTable('ia_conocimiento_versiones')) {
            Schema::create('ia_conocimiento_versiones', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conocimiento_id')->index();
                $table->unsignedInteger('version');
                $table->enum('accion', ['creada', 'editada', 'borrada', 'restaurada']);
                $table->string('tema', 80);
                $table->string('titulo', 190);
                $table->mediumText('contenido');
                $table->string('nivel', 20);
                $table->boolean('activo');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('por', 120)->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('ia_hijas')) {
            Schema::create('ia_hijas', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('nombre', 120);
                $table->string('descripcion', 255)->nullable();
                $table->enum('canal', ['chat_interno', 'whatsapp', 'voz', 'interno'])->default('interno');
                $table->enum('nivel', ['publico', 'clientes', 'interno', 'confidencial'])->default('interno');
                $table->text('personalidad')->nullable();
                $table->mediumText('instrucciones')->nullable();
                $table->boolean('usar_conocimiento')->default(false);
                $table->unsignedBigInteger('api_integration_id')->nullable();
                $table->string('modelo', 100)->nullable();
                $table->unsignedBigInteger('voz_api_integration_id')->nullable();
                $table->string('modelo_oido', 100)->nullable();
                $table->string('modelo_voz', 100)->nullable();
                $table->json('capacidades')->nullable();
                $table->boolean('activa')->default(true);
                $table->boolean('de_fabrica')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ia_hija_secciones')) {
            Schema::create('ia_hija_secciones', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 80)->unique();
                $table->unsignedBigInteger('ia_hija_id')->index();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('ia_hija_id')->references('id')->on('ia_hijas')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('ia_sugerencias')) {
            Schema::create('ia_sugerencias', function (Blueprint $table) {
                $table->id();
                $table->enum('tipo', ['respuesta_persona', 'correccion', 'pregunta_sin_respuesta', 'dato_cliente', 'entrenamiento']);
                $table->string('tema', 80)->nullable();
                $table->string('titulo', 190);
                $table->mediumText('contenido')->nullable();
                $table->enum('nivel', ['publico', 'clientes', 'interno', 'confidencial'])->default('interno');
                $table->enum('estado', ['pendiente', 'aplicada', 'rechazada'])->default('pendiente')->index();
                $table->boolean('automatica')->default(false);
                $table->unsignedBigInteger('ia_chat_id')->nullable()->index();
                $table->unsignedBigInteger('ia_hija_id')->nullable();
                $table->unsignedBigInteger('conocimiento_id')->nullable();
                $table->string('motivo', 255)->nullable();
                $table->unsignedBigInteger('revisado_por')->nullable();
                $table->timestamp('revisado_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ia_sugerencias');
        Schema::dropIfExists('ia_hija_secciones');
        Schema::dropIfExists('ia_hijas');
        Schema::dropIfExists('ia_conocimiento_versiones');
        Schema::dropIfExists('ia_conocimiento');
        Schema::dropIfExists('ia_padre');
    }
};
