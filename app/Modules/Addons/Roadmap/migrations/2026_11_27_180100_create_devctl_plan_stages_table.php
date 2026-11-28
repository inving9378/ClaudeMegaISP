<?php

use App\Modules\Addons\Roadmap\Services\Control\PlanInicial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #2206 — etapas del plan maestro y la etapa confirmada de cada componente (null = sin confirmar).
 * Congelar una etapa es un aviso: no frena el despacho. Aditiva.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('devctl_plan_stages')) {
            Schema::create('devctl_plan_stages', function (Blueprint $t) {
                $t->id();
                $t->string('clave', 60)->unique();
                $t->string('nombre', 190);
                $t->unsignedSmallInteger('orden');
                $t->text('condiciones_avance')->nullable();   // null = sin definir
                $t->boolean('congelada')->default(false);
                $t->text('motivo_congelamiento')->nullable();
                $t->json('historial')->nullable();            // cambios hechos por personas
                $t->unsignedBigInteger('actualizada_por_id')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasColumn('devctl_components', 'plan_stage_id')) {
            Schema::table('devctl_components', function (Blueprint $t) {
                $t->foreignId('plan_stage_id')->nullable()->constrained('devctl_plan_stages')->nullOnDelete();
            });
        }

        $ahora = now();
        foreach (array_values(PlanInicial::ETAPAS) as $i => $etapa) {
            $clave = array_keys(PlanInicial::ETAPAS)[$i];
            DB::table('devctl_plan_stages')->insertOrIgnore([
                'clave' => $clave, 'nombre' => $etapa['nombre'], 'orden' => $i + 1,
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devctl_components', 'plan_stage_id')) {
            Schema::table('devctl_components', function (Blueprint $t) {
                $t->dropConstrainedForeignId('plan_stage_id');
            });
        }
        Schema::dropIfExists('devctl_plan_stages');
    }
};
