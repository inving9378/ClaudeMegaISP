<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * Item #2552 — al reanudar una pausa vieja, colision-check regresaba a `aprobado_*` un item que ya
 * estaba en main marcado `listo-para-ver` (caso #2518, 6-dic 17:27). Ahora solo suelta el candado.
 */
class ReanudarColisionListoParaVerTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function pausado(string $estado): RoadmapItem
    {
        $ganador = RoadmapItem::create([
            'title'             => 'Ganador ya cerrado '.uniqid(),
            'estado_aprobacion' => 'completado',
            'status'            => 'pending',
            'merge_commit'      => 'abc1234',
        ]);

        $item = RoadmapItem::create([
            'title'             => 'Item con pausa vieja '.uniqid(),
            'estado_aprobacion' => $estado,
            'status'            => 'pending',
        ]);
        $item->colision_pausada_por = $ganador->id;
        $item->colision_pausada_at  = now();
        $item->worker_sid           = 'wt-9';
        $item->estado_previo_claim  = 'aprobado_irving';
        $item->save();

        return $item;
    }

    public function test_listo_para_ver_con_pausa_vieja_sigue_listo_para_ver_y_suelta_el_candado(): void
    {
        $item = $this->pausado('listo-para-ver');
        $this->assertSame('listo-para-ver', $item->fresh()->estado_aprobacion, 'Precondición del fixture.');

        $reanudados = (new RoadmapCircuitoService())->reanudarColisionesResueltas();

        $fresco = $item->fresh();
        $this->assertNotContains($item->id, $reanudados);
        $this->assertSame('listo-para-ver', $fresco->estado_aprobacion);
        $this->assertNull($fresco->colision_pausada_por);
        $this->assertNull($fresco->colision_pausada_at);
        $this->assertNull($fresco->worker_sid);
    }

    public function test_en_progreso_pausado_si_se_reanuda_a_su_estado_previo(): void
    {
        $item = $this->pausado('en_progreso');

        $reanudados = (new RoadmapCircuitoService())->reanudarColisionesResueltas();

        $this->assertContains($item->id, $reanudados);
        $this->assertSame('aprobado_irving', $item->fresh()->estado_aprobacion);
    }
}
