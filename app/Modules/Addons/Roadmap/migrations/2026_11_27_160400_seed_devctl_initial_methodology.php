<?php

use App\Modules\Addons\Roadmap\Models\DevctlMethodology;
use App\Modules\Addons\Roadmap\Services\Control\MetodologiaInicial;
use App\Modules\Addons\Roadmap\Services\Control\MetodologiaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** #2201 — siembra la versión 1 (niveles sin aprobar) solo si no hay ninguna. */
return new class extends Migration {
    public function up(): void
    {
        if (DevctlMethodology::query()->exists()) {
            return;
        }
        $servicio = app(MetodologiaService::class);
        $servicio->activar($servicio->crearVersion(MetodologiaInicial::definicion(), null));
    }

    public function down(): void
    {
        // Solo quita lo sembrado si nadie lo usó; dimensiones y criterios caen en cascada.
        DB::table('devctl_methodologies')
            ->where('version', 1)->whereNull('creada_por_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('devctl_assessments')
                ->whereColumn('devctl_assessments.methodology_id', 'devctl_methodologies.id'))
            ->delete();
    }
};
