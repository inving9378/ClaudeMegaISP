<?php

use App\Modules\Addons\Roadmap\Models\DevctlPriorityConfig;
use App\Modules\Addons\Roadmap\Services\Control\ConfiguracionPrioridad;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #2206 (Control de desarrollo, Fase 4.a) — configuración versionada del motor de prioridades y
 * calificaciones append-only (la vigente es la última de cada componente). Aditiva.
 * No toca roadmap_items: ni su priority ni el despacho.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('devctl_priority_config')) {
            Schema::create('devctl_priority_config', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('version')->unique();
                $t->json('pesos');                       // factor => peso (suman 100)
                $t->json('umbrales');                    // P0..P3 => puntaje mínimo
                $t->json('escalamientos');               // regla => prioridad mínima
                $t->unsignedSmallInteger('tope_desbloqueos'); // desbloqueos que valen el factor completo
                $t->text('notas');
                $t->unsignedBigInteger('creada_por_id')->nullable(); // null = sembrada
                $t->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('devctl_priority_scores')) {
            Schema::create('devctl_priority_scores', function (Blueprint $t) {
                $t->id();
                $t->foreignId('component_id')->constrained('devctl_components')->restrictOnDelete();
                $t->foreignId('config_id')->constrained('devctl_priority_config')->restrictOnDelete();
                $t->json('factores');                    // solo lo declarado por la persona
                $t->json('escalamientos');               // regla => justificación
                $t->string('esfuerzo', 20)->default('sin_informacion'); // aparte: no entra al puntaje
                $t->string('ajuste_nivel', 2)->nullable();
                $t->text('motivo');
                $t->json('resultado');                   // cálculo tal como estaba al registrarlo
                $t->unsignedBigInteger('registrado_por_id');
                $t->timestamp('created_at')->nullable();
                $t->index(['component_id', 'id']);
            });
        }

        if (! DevctlPriorityConfig::query()->exists()) {
            DevctlPriorityConfig::create(ConfiguracionPrioridad::inicial() + ['version' => 1]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('devctl_priority_scores');
        Schema::dropIfExists('devctl_priority_config');
    }
};
