<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Tests\TestCase;

/** #1823 — opción recomendada dev-only al crear seguimientos de preguntas sin resolver (#1008). */
class OpcionRecomendadaSeguimientosTest extends TestCase
{
    private function item(string $texto): array
    {
        $i = new RoadmapItem(['title' => 'Item de prueba']);
        $p = ['id' => 'q1', 'pregunta' => $texto, 'requiere_irving' => true, 'opcion_elegida' => null, 'opciones' => [
            ['texto' => 'A', 'recomendada' => true, 'reversible' => true],
            ['texto' => 'B', 'recomendada' => false, 'reversible' => true],
        ]];

        return [$i, [$p]];
    }

    private function interruptor(bool $on): void
    {
        app(RoadmapCircuitoService::class)->setOpcionRecomendadaDev($on, 'test');
    }

    public function test_dev_only_toma_la_recomendada(): void
    {
        $this->interruptor(true);
        [$i, $p] = $this->item('¿Dónde pongo el archivo?');
        $r = app(JarvisService::class)->resolverConOpcionRecomendada($i, $p);
        $this->assertCount(1, $r['resueltas']);
        $this->assertSame([], $r['pendientes']);
        $this->assertSame('opcion_1', $r['resueltas'][0]['opcion_elegida']);
    }

    public function test_frontera_dura_sigue_con_irving(): void
    {
        $this->interruptor(true);
        [$i, $p] = $this->item('¿Se hace el cobro real en producción?');
        $r = app(JarvisService::class)->resolverConOpcionRecomendada($i, $p);
        $this->assertSame([], $r['resueltas']);
        $this->assertCount(1, $r['pendientes']);
    }

    public function test_interruptor_apagado_es_como_antes(): void
    {
        $this->interruptor(false);
        [$i, $p] = $this->item('¿Dónde pongo el archivo?');
        $r = app(JarvisService::class)->resolverConOpcionRecomendada($i, $p);
        $this->assertSame([], $r['resueltas']);
        $this->assertCount(1, $r['pendientes']);
    }
}
