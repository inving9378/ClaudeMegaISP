<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\CreatesApplication;

/** #2247 — un paraguas con su trabajo ya mezclado y aprobado cuenta como cumplido para sus dependientes. */
class DependenciaParaguasMezcladoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        config(['circuito.dependencia_paraguas_mezclado.enabled' => true]);
    }

    private function item(array $campos = []): RoadmapItem
    {
        $i = RoadmapItem::create(['title' => 'Pendiente de ejemplo ' . uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'aprobado_irving', 'priority' => 'media', 'nivel_riesgo' => 'A', 'modulo' => 'Modulo de ejemplo']);
        if ($campos) {
            DB::table('roadmap_items')->where('id', $i->id)->update($campos);
        }

        return $i->fresh();
    }

    private function paraguas(array $campos = []): RoadmapItem
    {
        $p = $this->item($campos + ['merge_commit' => 'abc1234', 'excluir_pool_automatico' => 1]);
        $this->item(['origen_item_id' => $p->id]);

        return $p;
    }

    private function espera(RoadmapItem $previo): ?array
    {
        $dep = $this->item(['depende_de' => json_encode([$previo->id])]);

        return app(RoadmapCircuitoService::class)->esperandoDependencias($dep->id);
    }

    public function test_paraguas_mezclado_con_partes_abiertas_libera_al_dependiente(): void
    {
        $p   = $this->paraguas();
        $dep = $this->item(['depende_de' => json_encode([$p->id])]);
        $svc = app(RoadmapCircuitoService::class);

        $this->assertNull($svc->esperandoDependencias($dep->id));
        $this->assertCount(1, $svc->filtrarConDependenciasCerradas(collect([$dep])));
        $this->assertSame([], $svc->previosPendientesDeMerge($dep->id), 'su código ya está en main: no frena el merge');
        $this->assertSame('aprobado_irving', $p->fresh()->estado_aprobacion, 'el paraguas sigue abierto');
    }

    public function test_paraguas_sin_mezclar_o_sin_aprobar_sigue_frenando(): void
    {
        $this->assertNotNull($this->espera($this->paraguas(['merge_commit' => null])));
        $this->assertNotNull($this->espera($this->paraguas(['esperando_merge_irving' => 1])));
        $this->assertNotNull($this->espera($this->paraguas(['estado_aprobacion' => 'requiere_irving'])));
    }

    public function test_item_normal_no_cambia(): void
    {
        // Mezclado y aprobado pero sin partes abiertas (ni siquiera un [RESPUESTA] cuenta).
        $normal = $this->item(['merge_commit' => 'abc1234']);
        $this->item(['origen_item_id' => $normal->id, 'tipo' => 'respuesta']);

        $this->assertNotNull($this->espera($normal));
        $this->assertNull($this->espera($this->item(['estado_aprobacion' => 'completado', 'merge_commit' => 'abc1234'])));
    }

    public function test_interruptor_apagado_restaura_la_regla_y_se_reporta_el_freno(): void
    {
        config(['circuito.dependencia_paraguas_mezclado.enabled' => false]);
        $p   = $this->paraguas();
        $dep = $this->item(['depende_de' => json_encode([$p->id])]);
        $svc = app(RoadmapCircuitoService::class);

        $this->assertNotNull($svc->esperandoDependencias($dep->id));
        $this->assertSame([$p->id], $svc->frenadosPorParaguasMezclado()[$dep->id] ?? null);

        config(['circuito.dependencia_paraguas_mezclado.enabled' => true]);
        $this->assertArrayNotHasKey($dep->id, $svc->frenadosPorParaguasMezclado());
    }
}
