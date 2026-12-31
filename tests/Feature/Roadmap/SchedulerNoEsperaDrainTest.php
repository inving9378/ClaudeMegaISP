<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\MergeRunner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #3971 — pedir el drain no espera a que termine y no lanza un segundo si ya hay uno vivo. */
class SchedulerNoEsperaDrainTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;
    use CandadosMergeTemporales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarCandadosMergeTemporales();
    }

    private function runner(): MergeRunner
    {
        $r = new class(app(\App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService::class), app(\App\Modules\Addons\Roadmap\Services\JarvisIndiceService::class)) extends MergeRunner {
            public array $lanzados = [];
            protected function lanzarProceso(string $cmd): void
            {
                $this->lanzados[] = $cmd; // simula un drain de 10 s sin esperarlo
            }
        };

        return $r;
    }

    public function test_lanza_aparte_y_regresa_de_inmediato(): void
    {
        $r = $this->runner();
        $t = microtime(true);
        $this->assertSame('lanzado', $r->lanzarDrainAparte());
        $this->assertLessThan(3, microtime(true) - $t);
        $this->assertCount(1, $r->lanzados);
        $this->assertStringContainsString('circuito:merge-run', $r->lanzados[0]);
    }

    public function test_con_candado_tomado_no_lanza_segundo(): void
    {
        $r = $this->runner();
        $fh = fopen((string) config('circuito.merge_lock'), 'c');
        flock($fh, LOCK_EX | LOCK_NB);
        $this->assertSame('en_curso', $r->lanzarDrainAparte());
        $this->assertCount(0, $r->lanzados);
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}
