<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Encuesta de atención de Mostrador (23-nov-2026; plática de Irving del 17-nov: «una encuesta breve, dos o tres
 * preguntas, para ir midiendo la calidad de servicio»; David: «se envía por correo o llamada»).
 *  - talento_encuestas_atencion: una por ticket que levantó alguien de Mostrador para un cliente. Sale al día
 *    siguiente por correo (liga con token) o queda en «Por llamar»; quien llama captura las respuestas.
 *  - talento_weekly_rules.bono_atencion / atencion_minima: la regla del puesto paga el bono de la semana si el
 *    promedio de sus encuestas contestadas llega al mínimo. Null = el puesto no lo usa.
 * Ver EncuestaAtencionService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('talento_encuestas_atencion')) {
            Schema::create('talento_encuestas_atencion', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id')->unique();
                $table->foreignId('colaborador_id')->constrained('talento_colaboradores')->cascadeOnDelete();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->string('canal', 10);
                $table->string('correo')->nullable();
                $table->string('telefono', 30)->nullable();
                $table->string('token', 64)->unique();
                $table->string('estado', 15)->default('pendiente');
                $table->timestamp('enviada_at')->nullable();
                $table->unsignedTinyInteger('intentos_llamada')->default(0);
                $table->timestamp('ultimo_intento_at')->nullable();
                $table->unsignedTinyInteger('calificacion')->nullable();
                $table->string('resuelto', 10)->nullable();
                $table->text('comentario')->nullable();
                $table->timestamp('respondida_at')->nullable();
                $table->unsignedBigInteger('capturada_por')->nullable();
                $table->timestamps();
                $table->index(['estado', 'created_at'], 'talento_enc_atencion_estado_idx');
                $table->index(['colaborador_id', 'respondida_at'], 'talento_enc_atencion_colab_idx');
                $table->index('client_id', 'talento_enc_atencion_cliente_idx');
            });
        }
        if (! Schema::hasColumn('talento_weekly_rules', 'bono_atencion')) {
            Schema::table('talento_weekly_rules', function (Blueprint $table) {
                $table->decimal('bono_atencion', 10, 2)->nullable()->after('calificacion_minima');
                $table->decimal('atencion_minima', 3, 2)->nullable()->after('bono_atencion');
            });
        }
    }

    public function down(): void
    {
        Schema::table('talento_weekly_rules', function (Blueprint $table) {
            foreach (['bono_atencion', 'atencion_minima'] as $columna) {
                if (Schema::hasColumn('talento_weekly_rules', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
        Schema::dropIfExists('talento_encuestas_atencion');
    }
};
