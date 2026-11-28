<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\MergeRunner;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #1750 — qué pruebas corre el MergeRunner por nombre y la compuerta #1320; reversa apagada por default. */
class MergeRunnerPruebasPorNombreTest extends TestCase
{
    use CreatesApplication;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/mr-pruebas-' . uniqid();
        foreach (['tests/Feature/MapaRed', 'tests/Feature/Roadmap'] as $d) {
            mkdir($this->dir . '/' . $d, 0777, true);
        }
        foreach (['tests/Feature/MapaRed/RendimientoApiTest.php', 'tests/Feature/Roadmap/FooBarTest.php',
            'tests/Feature/Roadmap/OtraTest.php'] as $f) {
            file_put_contents($this->dir . '/' . $f, '<?php');
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function runner(): object
    {
        $dir = $this->dir;
        $r = new class(app(\App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService::class), app(\App\Modules\Addons\Roadmap\Services\JarvisIndiceService::class)) extends MergeRunner {
            public string $dir = '';
            protected function workDir(): string { return $this->dir; }
            public function archivos(array $c): array { return $this->archivosDePrueba($c); }
        };
        $r->dir = $dir;

        return $r;
    }

    public function test_corre_las_pruebas_del_diff_y_las_del_mismo_nombre_que_la_clase(): void
    {
        $a = $this->runner()->archivos([
            'tests/Feature/Roadmap/OtraTest.php', 'tests/Feature/Roadmap/NoExisteTest.php',
            'app/Modules/Addons/Roadmap/Services/FooBar.php',
        ]);
        $this->assertSame(['tests/Feature/Roadmap/OtraTest.php', 'tests/Feature/Roadmap/FooBarTest.php'], $a);
    }

    public function test_compuerta_1320_solo_si_toca_endpoints_de_mapa_de_red(): void
    {
        $r = $this->runner();
        $this->assertContains('tests/Feature/MapaRed/RendimientoApiTest.php',
            $r->archivos(['app/Modules/Addons/MapaRed/routes.php']));
        $this->assertSame([], $r->archivos(['app/Modules/Addons/MapaRed/Models/Zzz.php']));
    }

    public function test_reversa_apagada_por_default(): void
    {
        $this->assertFalse(config('circuito.jarvis.automerge.reversa.enabled'));
    }
}
