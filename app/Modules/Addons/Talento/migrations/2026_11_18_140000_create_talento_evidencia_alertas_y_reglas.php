<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** #1710 (R1/F1): reglas configurables por tipo de orden y alertas de revisión de evidencia. Aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_evidencia_reglas')) {
            Schema::create('talento_evidencia_reglas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ot_type_id')->nullable()->index(); // null = todos los tipos
                $t->string('regla', 60);                                   // evidencia_completa | ubicacion | origen_galeria
                $t->boolean('activa')->default(true);
                $t->string('severidad', 10)->default('aviso');             // info | aviso | bloquea
                $t->json('parametros')->nullable();                        // p. ej. {"distancia_m":300,"referencia":"caja"}
                $t->boolean('usa_ia')->default(false);
                $t->timestamps();
                $t->unique(['ot_type_id', 'regla']);
            });
        }

        if (! Schema::hasTable('talento_evidencia_alertas')) {
            Schema::create('talento_evidencia_alertas', function (Blueprint $t) {
                $t->id();
                $t->string('origen', 12);                 // work_order | task
                $t->unsignedBigInteger('orden_id');
                $t->unsignedBigInteger('media_id')->nullable();
                $t->string('regla', 60);
                $t->string('semaforo', 10);               // verde | amarillo | rojo
                $t->string('mensaje', 500);
                $t->json('resultado')->nullable();        // solo comparaciones; nunca texto leído
                $t->string('estado', 12)->default('abierta'); // abierta | corregida | autorizada | descartada
                $t->timestamp('detectada_at')->useCurrent();
                $t->timestamp('resuelta_at')->nullable();
                $t->unsignedBigInteger('resuelta_por')->nullable();
                $t->string('motivo_resolucion', 500)->nullable();
                $t->timestamps();
                $t->index(['origen', 'orden_id', 'estado'], 'tea_orden_estado_idx');
            });
        }

        if (Schema::hasTable('talento_work_order_media')) {
            Schema::table('talento_work_order_media', function (Blueprint $t) {
                if (! Schema::hasColumn('talento_work_order_media', 'origen_captura')) {
                    $t->string('origen_captura', 12)->default('desconocido'); // camara | galeria | desconocido
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('talento_work_order_media', 'origen_captura')) {
            Schema::table('talento_work_order_media', fn (Blueprint $t) => $t->dropColumn('origen_captura'));
        }
        Schema::dropIfExists('talento_evidencia_alertas');
        Schema::dropIfExists('talento_evidencia_reglas');
    }
};
