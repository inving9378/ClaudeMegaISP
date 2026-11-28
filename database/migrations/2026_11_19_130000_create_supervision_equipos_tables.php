<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supervisión de equipos (item #1863, S0). Solo tablas nuevas: aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supervision_areas')) {
            Schema::create('supervision_areas', function (Blueprint $t) {
                $t->id();
                $t->string('nombre', 100);
                $t->string('slug', 100)->unique();
                $t->boolean('activo')->default(true);
                $t->timestamps();
            });
            $now = now();
            foreach (['mostrador' => 'Mostrador', 'planta-interna' => 'Planta interna', 'planta-externa' => 'Planta externa',
                'soporte' => 'Soporte', 'ventas' => 'Ventas', 'cobranza' => 'Cobranza'] as $slug => $nombre) {
                DB::table('supervision_areas')->insert(['nombre' => $nombre, 'slug' => $slug, 'activo' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (! Schema::hasTable('supervision_asignaciones')) {
            Schema::create('supervision_asignaciones', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('supervisor_user_id')->index();
                $t->unsignedBigInteger('subalterno_user_id')->unique(); // un solo supervisor directo
                $t->date('vigente_desde')->nullable();
                $t->unsignedBigInteger('asignado_por')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('supervision_asignaciones_historial')) {
            Schema::create('supervision_asignaciones_historial', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('subalterno_user_id')->index();
                $t->unsignedBigInteger('de_supervisor_user_id')->nullable();
                $t->unsignedBigInteger('a_supervisor_user_id')->nullable();
                $t->unsignedBigInteger('cambiado_por')->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('supervision_supervisor_areas')) {
            Schema::create('supervision_supervisor_areas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('supervisor_user_id');
                $t->unsignedBigInteger('area_id');
                $t->timestamps();
                $t->unique(['supervisor_user_id', 'area_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supervision_supervisor_areas');
        Schema::dropIfExists('supervision_asignaciones_historial');
        Schema::dropIfExists('supervision_asignaciones');
        Schema::dropIfExists('supervision_areas');
    }
};
