<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Panel de Seguridad: actividad por IP (por hora y por minuto), resumen por IP, bloqueos con su
 * historial, IPs confiables, reglas automáticas y hasta dónde se leyó cada log.
 *
 * Los logs no se copian: solo se guardan conteos por hora (90 días; el tráfico sin ataques, 30)
 * y unas cuantas líneas de ejemplo por IP.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('seguridad_actividad')) {
            Schema::create('seguridad_actividad', function (Blueprint $table) {
                $table->id();
                $table->dateTime('hora');
                $table->string('ip', 45);
                $table->string('servicio', 40);
                // '' y 0 en vez de NULL: con NULL el índice único dejaría filas repetidas.
                $table->string('proto', 4)->default('');
                $table->unsignedInteger('puerto')->default(0);
                $table->unsignedInteger('intentos')->default(0);
                $table->unsignedInteger('peticiones')->default(0);
                $table->unsignedBigInteger('paquetes')->default(0);
                $table->unsignedBigInteger('bytes')->default(0);
                $table->json('detalle')->nullable();
                $table->unique(['hora', 'ip', 'servicio', 'proto', 'puerto'], 'seg_act_unica');
                $table->index(['ip', 'hora'], 'seg_act_ip');
                $table->index(['servicio', 'hora'], 'seg_act_servicio');
            });
        }

        if (! Schema::hasTable('seguridad_minutos')) {
            Schema::create('seguridad_minutos', function (Blueprint $table) {
                $table->dateTime('minuto');
                $table->string('ip', 45);
                $table->string('servicio', 40);
                $table->unsignedInteger('intentos')->default(0);
                $table->primary(['minuto', 'ip', 'servicio']);
                $table->index(['servicio', 'minuto'], 'seg_min_servicio');
            });
        }

        if (! Schema::hasTable('seguridad_ips')) {
            Schema::create('seguridad_ips', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 45)->unique();
                $table->dateTime('primera_vez');
                $table->dateTime('ultima_vez');
                $table->unsignedBigInteger('intentos')->default(0);
                $table->unsignedInteger('entradas_ssh')->default(0);
                $table->json('servicios')->nullable();
                $table->json('usuarios')->nullable();
                $table->json('muestras')->nullable();
                $table->timestamps();
                $table->index('ultima_vez');
            });
        }

        if (! Schema::hasTable('seguridad_bloqueos')) {
            Schema::create('seguridad_bloqueos', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 64);
                $table->string('tipo', 12);          // temporal | permanente
                $table->string('origen', 12);        // manual | automatico | reincidente | fail2ban
                $table->string('servicio', 40)->nullable();
                $table->string('jaula', 64)->nullable();
                $table->string('motivo', 255)->nullable();
                $table->dateTime('desde');
                $table->dateTime('hasta')->nullable();
                $table->unsignedBigInteger('creado_por')->nullable();
                $table->dateTime('quitado_en')->nullable();
                $table->unsignedBigInteger('quitado_por')->nullable();
                $table->string('quitado_motivo', 255)->nullable();
                $table->timestamps();
                $table->index(['ip', 'quitado_en'], 'seg_blo_ip');
                $table->index(['quitado_en', 'hasta'], 'seg_blo_activos');
                $table->index(['origen', 'desde'], 'seg_blo_origen');
            });
        }

        if (! Schema::hasTable('seguridad_confiables')) {
            Schema::create('seguridad_confiables', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 64)->unique();
                $table->string('nota', 255)->nullable();
                $table->unsignedBigInteger('creado_por')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('seguridad_reglas')) {
            Schema::create('seguridad_reglas', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 40)->unique();
                $table->boolean('activa')->default(true);
                $table->unsignedInteger('umbral');
                $table->unsignedInteger('ventana_seg');
                $table->unsignedInteger('duracion_seg')->nullable();   // null = para siempre
                $table->unsignedBigInteger('actualizado_por')->nullable();
                $table->timestamps();
            });

            $ahora = now();
            DB::table('seguridad_reglas')->insert([
                // Igual que la jaula de fail2ban de VoIP (paso 45): un teléfono mal configurado falla
                // unas cuantas veces por minuto; un ataque, miles.
                ['clave' => 'voip', 'activa' => true, 'umbral' => 20, 'ventana_seg' => 60, 'duracion_seg' => 86400, 'created_at' => $ahora, 'updated_at' => $ahora],
                ['clave' => 'ssh', 'activa' => true, 'umbral' => 10, 'ventana_seg' => 600, 'duracion_seg' => 86400, 'created_at' => $ahora, 'updated_at' => $ahora],
                ['clave' => 'web', 'activa' => true, 'umbral' => 30, 'ventana_seg' => 300, 'duracion_seg' => 86400, 'created_at' => $ahora, 'updated_at' => $ahora],
                // Decisión de Irving (2026-12-08): 3 bloqueos en 7 días → permanente, solo.
                ['clave' => 'reincidentes', 'activa' => true, 'umbral' => 3, 'ventana_seg' => 604800, 'duracion_seg' => null, 'created_at' => $ahora, 'updated_at' => $ahora],
            ]);
        }

        if (! Schema::hasTable('seguridad_lecturas')) {
            Schema::create('seguridad_lecturas', function (Blueprint $table) {
                $table->string('fuente', 191)->primary();
                $table->unsignedBigInteger('inodo')->nullable();
                $table->unsignedBigInteger('posicion')->default(0);
                $table->json('info')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seguridad_lecturas');
        Schema::dropIfExists('seguridad_reglas');
        Schema::dropIfExists('seguridad_confiables');
        Schema::dropIfExists('seguridad_bloqueos');
        Schema::dropIfExists('seguridad_ips');
        Schema::dropIfExists('seguridad_minutos');
        Schema::dropIfExists('seguridad_actividad');
    }
};
