<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grabar la ruta del recorrido desde la app (23-nov-2026, #1313; plática con el encargado de planta externa:
 * «como Geo Tracker, con paradas»). David: que empiece al tocar «Iniciar recorrido» y que marque como parada
 * cuando se está detenido más de 4 o 5 minutos.
 *  - talento_recorrido_puntos: los puntos que manda el teléfono (lat, lng, precisión y hora); un punto por
 *    recorrido y segundo, así un reenvío sin señal no se duplica.
 *  - talento_recorridos.paradas: las paradas calculadas de esos puntos; grabacion: grabando | terminada.
 *  - talento_avisos_ubicacion: quién aceptó el aviso de ubicación del recorrido y qué versión (#1314).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_recorrido_puntos')) {
            Schema::create('talento_recorrido_puntos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('recorrido_id')->constrained('talento_recorridos')->cascadeOnDelete();
                $table->decimal('lat', 10, 7);
                $table->decimal('lng', 10, 7);
                $table->unsignedSmallInteger('precision_m')->nullable();
                $table->unsignedInteger('t');
                $table->unique(['recorrido_id', 't'], 'talento_rec_puntos_unico');
            });
        }
        if (! Schema::hasColumn('talento_recorridos', 'paradas')) {
            Schema::table('talento_recorridos', function (Blueprint $table) {
                $table->json('paradas')->nullable()->after('bbox');
                $table->string('grabacion', 12)->nullable()->after('paradas');
            });
        }
        if (! Schema::hasTable('talento_avisos_ubicacion')) {
            Schema::create('talento_avisos_ubicacion', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedSmallInteger('version');
                $table->timestamp('aceptado_at');
                $table->timestamps();
                $table->unique(['user_id', 'version'], 'talento_avisos_ubicacion_unico');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_avisos_ubicacion');
        Schema::table('talento_recorridos', function (Blueprint $table) {
            foreach (['grabacion', 'paradas'] as $columna) {
                if (Schema::hasColumn('talento_recorridos', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
        Schema::dropIfExists('talento_recorrido_puntos');
    }
};
