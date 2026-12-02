<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2-dic-2026 (jefe de planta externa): tiempo estimado contra tiempo real de cada orden.
 * - tasks: lo que el jefe estima (minutos), lo que de verdad tardó al cerrarla y por qué tardó más.
 * - talento_orden_tiempos: los tramos en que cada persona estuvo trabajando la orden (de iniciar o continuar a pausar,
 *   cerrar o terminar su día). El tiempo real es la unión de esos tramos: si van tres juntos dos horas, son dos horas.
 * Solo agrega columnas y una tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            if (! Schema::hasColumn('tasks', 'estimado_minutos')) {
                $t->unsignedInteger('estimado_minutos')->nullable();
            }
            if (! Schema::hasColumn('tasks', 'minutos_reales')) {
                $t->unsignedInteger('minutos_reales')->nullable();
            }
            if (! Schema::hasColumn('tasks', 'motivo_excedido')) {
                $t->text('motivo_excedido')->nullable();
            }
        });

        if (! Schema::hasTable('talento_orden_tiempos')) {
            Schema::create('talento_orden_tiempos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tarea_id');
                $t->unsignedBigInteger('user_id');
                $t->dateTime('inicio_at');
                $t->dateTime('fin_at')->nullable();
                $t->string('fin_motivo', 20)->nullable(); // pausa | cierre | otra_orden | trayecto | dia | incidencia
                $t->timestamps();
                $t->index('tarea_id');
                $t->index(['user_id', 'fin_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('talento_orden_tiempos');
        Schema::table('tasks', function (Blueprint $t) {
            foreach (['estimado_minutos', 'minutos_reales', 'motivo_excedido'] as $c) {
                if (Schema::hasColumn('tasks', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
