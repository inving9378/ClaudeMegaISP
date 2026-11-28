<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisIndiceService;
use App\Modules\Addons\Roadmap\Services\MergeRunner;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #1824 — un previo terminado que espera merge libera a su dependiente para EMPEZAR, no para MEZCLAR. */
class EncadenarPrevioEsperandoMergeTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function previo(array $extra = []): RoadmapItem
    {
        return RoadmapItem::create($extra + [
            'title' => 'Previo ' . uniqid(), 'status' => 'pending', 'estado_aprobacion' => 'completado',
            'esperando_merge_irving' => true, 'branch' => 'circuito/item-previo-' . uniqid(),
        ]);
    }

    private function dependiente(RoadmapItem $previo): RoadmapItem
    {
        return RoadmapItem::create([
            'title' => 'Dep ' . uniqid(), 'status' => 'pending', 'estado_aprobacion' => 'aprobado_revisor',
            'depende_de' => [$previo->id], 'branch' => 'circuito/item-dep-' . uniqid(),
        ]);
    }

    public function test_previo_esperando_merge_no_frena_el_inicio(): void
    {
        $dep = $this->dependiente($this->previo());
        $this->assertNull(app(RoadmapCircuitoService::class)->esperandoDependencias($dep->id));
    }

    public function test_previo_sin_terminar_sigue_frenando(): void
    {
        $dep = $this->dependiente($this->previo(['estado_aprobacion' => 'en_progreso']));
        $this->assertNotNull(app(RoadmapCircuitoService::class)->esperandoDependencias($dep->id));
    }

    public function test_lista_los_previos_pendientes_de_merge(): void
    {
        $p = $this->previo();
        $dep = $this->dependiente($p);
        $this->assertSame([$p->id => $p->branch], app(RoadmapCircuitoService::class)->previosPendientesDeMerge($dep->id));
    }

    public function test_merge_runner_no_mezcla_al_dependiente_antes_que_el_previo(): void
    {
        $dep = $this->dependiente($this->previo(['branch' => 'main']));
        // 'main' es ancestro de main → el previo ya "está": no frena por orden (llega a otro motivo).
        // Con una rama inexistente el git no es ancestro de main → frena con el mensaje de orden.
        $p2 = $this->previo(['branch' => 'circuito/item-inexistente-1824']);
        $dep2 = $this->dependiente($p2);
        $dep2->branch = 'main';
        $dep2->save();
        $r = (new MergeRunner(app(RoadmapCircuitoService::class), new JarvisIndiceService()))->performMerge($dep2);
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('orden de mezcla', $r['salida']);
        $this->assertFalse($r['escalado']);
    }
}
