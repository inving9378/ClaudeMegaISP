<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use Tests\TestCase;

/** #1463 — circuito:cabida no debe pedir descomponer lo que ya no se puede dividir. */
class CabidaProfundidadMaximaTest extends TestCase
{
    private function item(array $o = []): RoadmapItem
    {
        $i = new RoadmapItem();
        $i->title = 'x';
        $i->forceFill(array_merge(['nivel_riesgo' => 'B', 'estado_aprobacion' => 'en_progreso', 'veces_timeouteo' => 1], $o));
        $i->save();

        return $i;
    }

    public function test_item_normal_con_timeout_previo_no_cabe_como_hoy(): void
    {
        $r = app(JarvisService::class)->caberEnVuelta($this->item());
        $this->assertFalse($r['cabe']);
    }

    public function test_item_en_nivel_maximo_cabe(): void
    {
        $a = $this->item(['veces_timeouteo' => 0]);
        $b = $this->item(['origen_item_id' => $a->id]);
        $c = $this->item(['origen_item_id' => $b->id]);
        $r = app(JarvisService::class)->caberEnVuelta($c);
        $this->assertTrue($r['cabe']);
        $this->assertSame('profundidad_maxima_no_se_divide', $r['motivo']);
    }

    public function test_item_con_commits_propios_en_su_rama_cabe(): void
    {
        $svc = new class extends JarvisService {
            public function __construct() {}
            protected function ramaConCommitsPropios(RoadmapItem $item): bool { return true; }
        };
        $r = $svc->caberEnVuelta($this->item());
        $this->assertTrue($r['cabe']);
        $this->assertSame('rama_con_commits_propios_continua', $r['motivo']);
    }
}
