<?php

namespace Tests\Unit\Modules\Addons\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\AutopilotService;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use PHPUnit\Framework\TestCase; // puro: sin Laravel ni BD.

/**
 * #1818 — autopilot: una pregunta `requiere_irving` dev-only (sin frontera dura) se destraba con la
 * opción recomendada; frontera dura sigue con Irving; interruptor apagado = comportamiento anterior.
 */
class AutopilotOpcionRecomendadaDevTest extends TestCase
{
    private function veredicto(bool $interruptor, string $pregunta, string $opcion): ?string
    {
        $circ = $this->createMock(RoadmapCircuitoService::class);
        $circ->method('opcionRecomendadaDev')->willReturn($interruptor);
        $svc = new AutopilotService($circ);

        $item = new RoadmapItem(['title' => 'Ajuste de texto en la Torre']);
        $m = new \ReflectionMethod($svc, 'fronteraDeLaPregunta');
        $m->setAccessible(true);

        return $m->invoke($svc, $item, [
            'id' => 'q1', 'pregunta' => $pregunta,
            'opciones' => [['texto' => $opcion, 'recomendada' => true]],
        ]);
    }

    public function test_dev_only_se_destraba_con_la_recomendada(): void
    {
        $this->assertNull($this->veredicto(true, '¿Qué texto lleva el aviso?', 'Opción 1: texto corto'));
    }

    public function test_frontera_dura_sigue_con_irving(): void
    {
        $r = $this->veredicto(true, '¿Se cambia el cobro de la factura?', 'Opción 1: sí');
        $this->assertNotNull($r);
        $this->assertStringContainsString('frontera dura', $r);
    }

    public function test_interruptor_apagado_es_el_comportamiento_anterior(): void
    {
        $this->assertNotNull($this->veredicto(false, '¿Qué texto lleva el aviso?', 'Opción 1: texto corto'));
    }
}
