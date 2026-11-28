<?php

namespace Tests\Unit\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapIntakeService;
use Tests\TestCase;

/** #1815 — completitud del intake (sin tocar BD: evalúa items sin guardar). */
class IntakeCompletitudTest extends TestCase
{
    private function svc(): RoadmapIntakeService
    {
        return app(RoadmapIntakeService::class);
    }

    private function item(array $a): RoadmapItem
    {
        return (new RoadmapItem())->forceFill($a);
    }

    public function test_sin_modulo_es_incompleto_con_motivo(): void
    {
        $r = $this->svc()->evaluarCompletitud($this->item(['title' => 'X', 'description' => 'd']));
        $this->assertTrue($r['incompleto']);
        $this->assertStringContainsString('módulo', $r['motivo']);
    }

    public function test_sin_descripcion_solo_advierte(): void
    {
        $r = $this->svc()->evaluarCompletitud($this->item(['title' => 'X', 'modulo' => 'Roadmap']));
        $this->assertFalse($r['incompleto']);
        $this->assertNotEmpty($r['advertencias']);
    }

    public function test_interruptor_apagado_no_valida(): void
    {
        config(['circuito.intake_completitud.enabled' => false]);
        $r = $this->svc()->evaluarCompletitud($this->item(['title' => 'X']));
        $this->assertFalse($r['incompleto']);
    }
}
