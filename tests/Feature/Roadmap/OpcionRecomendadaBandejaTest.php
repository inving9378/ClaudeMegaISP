<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\OpcionRecomendadaDevService;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #1820: bandeja requiere_irving — dev-only se destraba con la recomendada; frontera dura y apagado = antes. */
class OpcionRecomendadaBandejaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function item(string $titulo): RoadmapItem
    {
        $i = new RoadmapItem();
        $i->title = $titulo;
        $i->description = 'Ajuste menor de la interfaz del circuito';
        $i->status = 'pending';
        $i->nivel_riesgo = 'A';
        $i->estado_aprobacion = 'requiere_irving';
        $i->preguntas = [[
            'id' => 'q1', 'pregunta' => '¿Dónde pongo el botón?', 'requiere_irving' => true,
            'opciones' => [
                ['texto' => 'Arriba', 'recomendada' => true, 'reversible' => true, 'confianza' => 'media'],
                ['texto' => 'Abajo', 'recomendada' => false],
            ],
        ]];
        $i->save();

        return $i;
    }

    public function test_dev_only_se_destraba_con_la_recomendada(): void
    {
        $i = $this->item('Mover botón de la lista');
        $r = app(OpcionRecomendadaDevService::class)->intentar($i, 'tecnico_seguro');
        $this->assertTrue($r['aplicado'], $r['motivo']);
        $i->refresh();
        $this->assertNotSame('requiere_irving', $i->estado_aprobacion);
        $this->assertSame(OpcionRecomendadaDevService::ACTOR, collect($i->log)->last()['por']);
    }

    public function test_frontera_dura_sigue_con_irving(): void
    {
        $i = $this->item('Cambiar el cobro mensual');
        $r = app(OpcionRecomendadaDevService::class)->intentar($i, 'tecnico_seguro');
        $this->assertFalse($r['aplicado']);
        $this->assertSame('requiere_irving', $i->fresh()->estado_aprobacion);

        $j = $this->item('Mover botón');
        $this->assertFalse(app(OpcionRecomendadaDevService::class)->intentar($j, 'dinero')['aplicado']);
    }

    public function test_interruptor_apagado_es_comportamiento_anterior(): void
    {
        app(RoadmapCircuitoService::class)->setOpcionRecomendadaDev(false, 'prueba');
        $i = $this->item('Mover botón de la lista');
        $r = app(OpcionRecomendadaDevService::class)->intentar($i, 'tecnico_seguro');
        $this->assertFalse($r['aplicado']);
        $this->assertSame('interruptor_apagado', $r['motivo']);
        $this->assertSame('requiere_irving', $i->fresh()->estado_aprobacion);
    }
}
