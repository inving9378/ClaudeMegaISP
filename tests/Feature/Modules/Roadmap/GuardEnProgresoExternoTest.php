<?php

namespace Tests\Feature\Modules\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #3245 — la vía externa no puede "despachar" un item escribiendo en_progreso (no usa la BD). */
class GuardEnProgresoExternoTest extends TestCase
{
    use CreatesApplication;

    public function test_rechaza_pasar_a_en_progreso_desde_fuera(): void
    {
        $item = new RoadmapItem(['estado_aprobacion' => 'requiere_irving', 'nivel_riesgo' => 'B']);

        $motivo = app(RoadmapCircuitoService::class)->guard($item, ['estado_aprobacion' => 'en_progreso']);

        $this->assertStringContainsString('en_progreso', (string) $motivo);
    }

    public function test_permite_comentar_y_reescribir_un_item_ya_reclamado(): void
    {
        $svc = app(RoadmapCircuitoService::class);
        $pendiente = new RoadmapItem(['estado_aprobacion' => 'requiere_irving', 'nivel_riesgo' => 'B']);
        $reclamado = new RoadmapItem(['estado_aprobacion' => 'en_progreso', 'nivel_riesgo' => 'B']);

        $this->assertNull($svc->guard($pendiente, ['comentarios_claude' => 'decisión']));
        $this->assertNull($svc->guard($reclamado, ['estado_aprobacion' => 'en_progreso']));
    }
}
