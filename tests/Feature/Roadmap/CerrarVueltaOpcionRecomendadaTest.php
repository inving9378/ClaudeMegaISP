<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/** #1822: circuito:cerrar-vuelta toma la opción recomendada dev-only; frontera dura y interruptor OFF = antes. */
class CerrarVueltaOpcionRecomendadaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function item(string $titulo, string $pregunta): RoadmapItem
    {
        $i = RoadmapItem::create([
            'title' => $titulo, 'status' => 'pending', 'priority' => 'media',
            'estado_aprobacion' => 'en_progreso', 'estado_previo_claim' => 'aprobado_revisor', 'worker_sid' => 'wt-t',
            'preguntas' => [[
                'id' => 'q1', 'pregunta' => $pregunta, 'requiere_irving' => true,
                'opciones' => [['texto' => 'A simple', 'recomendada' => true], ['texto' => 'B', 'recomendada' => false]],
            ]],
        ]);

        return $i;
    }

    private function cerrar(RoadmapItem $i): RoadmapItem
    {
        Artisan::call('circuito:cerrar-vuelta', ['item' => $i->id, '--sid' => 'wt-t', '--rc' => '0', '--inicio' => time()]);

        return $i->fresh();
    }

    public function test_dev_only_con_preguntas_se_destraba(): void
    {
        app(RoadmapCircuitoService::class)->setOpcionRecomendadaDev(true, 'prueba');
        $i = $this->cerrar($this->item('Ajustar texto del modal', '¿Qué texto va en el botón?'));
        $this->assertSame('aprobado_revisor', $i->estado_aprobacion);
        $this->assertSame('A simple', $i->preguntas[0]['opcion_elegida']);
        $this->assertContains('opcion_recomendada_dev', array_column($i->log, 'evento'));
    }

    public function test_frontera_dura_sigue_con_irving(): void
    {
        app(RoadmapCircuitoService::class)->setOpcionRecomendadaDev(true, 'prueba');
        $i = $this->cerrar($this->item('Cambiar cobro', '¿Se borrar los pagos de producción?'));
        $this->assertSame(1, (int) $i->vueltas_vacias);   // camino anterior: cuenta vuelta vacía
        $this->assertEmpty($i->preguntas[0]['opcion_elegida'] ?? null);
        $this->assertContains('opcion_recomendada_frontera_dura', array_column($i->log, 'evento'));
    }

    public function test_interruptor_apagado_es_comportamiento_anterior(): void
    {
        app(RoadmapCircuitoService::class)->setOpcionRecomendadaDev(false, 'prueba');
        $i = $this->cerrar($this->item('Ajustar texto del modal', '¿Qué texto va en el botón?'));
        $this->assertEmpty($i->preguntas[0]['opcion_elegida'] ?? null);
        $this->assertNotContains('opcion_recomendada_dev', array_column($i->log ?: [], 'evento'));
    }
}
