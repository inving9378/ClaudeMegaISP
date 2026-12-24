<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/** #2550 — un previo en `listo-para-ver` con su merge ya en main libera al dependiente para EMPEZAR. */
class DependenciaListoParaVerTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function previo(?string $mergeCommit): RoadmapItem
    {
        return RoadmapItem::create([
            'title' => 'Previo ' . uniqid(), 'status' => 'pending', 'estado_aprobacion' => 'listo-para-ver',
            'merge_commit' => $mergeCommit, 'branch' => 'circuito/item-previo-' . uniqid(),
        ]);
    }

    private function dependiente(RoadmapItem $previo): RoadmapItem
    {
        return RoadmapItem::create([
            'title' => 'Dep ' . uniqid(), 'status' => 'pending', 'estado_aprobacion' => 'aprobado_revisor',
            'depende_de' => [$previo->id],
        ]);
    }

    private function shaDeMain(): string
    {
        $p = new Process(['git', 'rev-parse', 'main'], base_path());
        $p->run();

        return trim($p->getOutput());
    }

    public function test_previo_listo_para_ver_con_merge_en_main_no_frena_el_inicio(): void
    {
        $sha = $this->shaDeMain();
        $this->assertNotSame('', $sha);
        $dep = $this->dependiente($this->previo($sha));
        $this->assertNull(app(RoadmapCircuitoService::class)->esperandoDependencias($dep->id));
    }

    public function test_previo_listo_para_ver_sin_merge_commit_sigue_frenando(): void
    {
        $dep = $this->dependiente($this->previo(null));
        $this->assertNotNull(app(RoadmapCircuitoService::class)->esperandoDependencias($dep->id));
    }

    public function test_previo_listo_para_ver_con_merge_fuera_de_main_sigue_frenando(): void
    {
        $dep = $this->dependiente($this->previo(str_repeat('0', 40)));
        $this->assertNotNull(app(RoadmapCircuitoService::class)->esperandoDependencias($dep->id));
    }

    public function test_previo_listo_para_ver_no_cuenta_como_pendiente_de_merge(): void
    {
        $p = $this->previo($this->shaDeMain());
        $dep = $this->dependiente($p);
        // Ya está en main: no hay rama que encadenar, aunque no sea `completado`.
        $this->assertArrayNotHasKey($p->id, app(RoadmapCircuitoService::class)->previosPendientesDeMerge($dep->id));
    }
}
