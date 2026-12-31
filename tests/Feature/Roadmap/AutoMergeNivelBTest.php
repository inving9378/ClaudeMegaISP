<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisIndiceService;
use App\Modules\Addons\Roadmap\Services\MergeRunner;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/**
 * #3576 — el mezclador automático toma nivel B detrás de la bandera `circuito_automerge_b_habilitado`.
 * Repo git temporal con ramas genéricas; el checkout real nunca se toca.
 */
class AutoMergeNivelBTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;
    use CandadosMergeTemporales;

    private array $tmpDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarCandadosMergeTemporales();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $d) {
            (new Process(['rm', '-rf', $d]))->run();
        }
        parent::tearDown();
    }

    private function git(string $dir, array $args): string
    {
        $p = new Process(array_merge(['git'], $args), $dir);
        $p->run();
        $this->assertTrue($p->isSuccessful(), 'git ' . implode(' ', $args) . ': ' . $p->getErrorOutput());

        return trim($p->getOutput());
    }

    private function repo(): string
    {
        $base = storage_path('framework/testing');
        @mkdir($base, 0775, true);
        $dir = $base . '/automerge-b-' . uniqid();
        mkdir($dir, 0775, true);
        $this->tmpDirs[] = $dir;
        $this->git($dir, ['init', '-q', '-b', 'main']);
        $this->git($dir, ['config', 'user.email', 't@t.local']);
        $this->git($dir, ['config', 'user.name', 'Test']);
        mkdir($dir . '/config');
        file_put_contents($dir . '/base.php', "<?php\n// base\n");
        file_put_contents($dir . '/config/route_permission.php', "<?php\nreturn [];\n");
        $this->git($dir, ['add', '.']);
        $this->git($dir, ['commit', '-q', '-m', 'base']);

        return $dir;
    }

    private function rama(string $dir, string $nombre, array $archivos): void
    {
        $this->git($dir, ['checkout', '-q', '-b', $nombre, 'main']);
        foreach ($archivos as $f => $c) {
            file_put_contents($dir . '/' . $f, $c);
            $this->git($dir, ['add', $f]);
        }
        $this->git($dir, ['commit', '-q', '-m', 'cambio ' . $nombre]);
        $this->git($dir, ['checkout', '-q', 'main']);
    }

    private function item(string $nivel, string $rama): RoadmapItem
    {
        return RoadmapItem::create([
            'title' => 'Item de prueba #3576 ' . uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'en_progreso', 'nivel_riesgo' => $nivel, 'branch' => $rama,
        ]);
    }

    private function runner(string $dir): MergeRunner
    {
        return new class($dir, new RoadmapCircuitoService(), new JarvisIndiceService()) extends MergeRunner {
            public function __construct(private string $d, RoadmapCircuitoService $s, JarvisIndiceService $j)
            {
                parent::__construct($s, $j);
            }

            protected function workDir(): string { return $this->d; }
            protected function checkoutPrincipalPath(): string { return $this->d; }
            protected function repoParaCandados(): ?string { return $this->d; }
            protected function regression(): array { return ['ok' => true, 'detalle' => 'stub']; }
        };
    }

    private function auto(): array
    {
        return ['trigger' => 'auto', 'by' => 'test'];
    }

    public function test_b_limpia_se_mezcla_con_bandera_y_pausa_bc_puesta(): void
    {
        $svc = new RoadmapCircuitoService();
        $svc->setAutoMergeBCPausado(true, 'test', 'prueba');
        $svc->setAutoMergeBHabilitado(true, 'test');
        $dir = $this->repo();
        $this->rama($dir, 'b-limpia', ['nuevo.php' => "<?php\n// nuevo\n"]);

        $res = $this->runner($dir)->performMerge($this->item('B', 'b-limpia'), $this->auto());

        $this->assertTrue($res['ok'], (string) ($res['salida'] ?? ''));
        $this->assertFileExists($dir . '/nuevo.php');
    }

    public function test_b_sin_bandera_no_se_mezcla(): void
    {
        $svc = new RoadmapCircuitoService();
        $svc->setAutoMergeBCPausado(true, 'test', 'prueba');
        $svc->setAutoMergeBHabilitado(false, 'test');
        $dir = $this->repo();
        $this->rama($dir, 'b-sin-bandera', ['nuevo.php' => "<?php\n"]);
        $antes = $this->git($dir, ['rev-parse', 'main']);

        $res = $this->runner($dir)->performMerge($this->item('B', 'b-sin-bandera'), $this->auto());

        $this->assertFalse($res['ok']);
        $this->assertSame($antes, $this->git($dir, ['rev-parse', 'main']));
    }

    public function test_b_que_toca_route_permission_se_retiene(): void
    {
        (new RoadmapCircuitoService())->setAutoMergeBHabilitado(true, 'test');
        $dir = $this->repo();
        $this->rama($dir, 'b-permisos', ['config/route_permission.php' => "<?php\nreturn ['x' => 1];\n"]);
        $antes = $this->git($dir, ['rev-parse', 'main']);
        $item = $this->item('B', 'b-permisos');

        $res = $this->runner($dir)->performMerge($item, $this->auto());

        $this->assertFalse($res['ok']);
        $this->assertSame($antes, $this->git($dir, ['rev-parse', 'main']));
        $this->assertContains('automerge_b_retenido', array_column($item->refresh()->log ?: [], 'evento'));
        $this->assertNotSame('completado', $item->estado_aprobacion);
    }

    public function test_b_con_conflicto_se_rechaza_sin_mover_main(): void
    {
        (new RoadmapCircuitoService())->setAutoMergeBHabilitado(true, 'test');
        $dir = $this->repo();
        $this->rama($dir, 'b-conflicto', ['base.php' => "<?php\n// version de la rama\n"]);
        file_put_contents($dir . '/base.php', "<?php\n// version de main\n");
        $this->git($dir, ['add', 'base.php']);
        $this->git($dir, ['commit', '-q', '-m', 'main avanza']);
        $antes = $this->git($dir, ['rev-parse', 'main']);

        $res = $this->runner($dir)->performMerge($this->item('B', 'b-conflicto'), $this->auto());

        $this->assertFalse($res['ok']);
        $this->assertSame($antes, $this->git($dir, ['rev-parse', 'main']));
        $this->assertSame('', $this->git($dir, ['status', '--porcelain']));
    }

    public function test_c_nunca_se_toma(): void
    {
        $svc = new RoadmapCircuitoService();
        $svc->setAutoMergeBHabilitado(true, 'test');
        $svc->setAutoMergeBCPausado(true, 'test', 'prueba');
        $dir = $this->repo();
        $this->rama($dir, 'c-rama', ['nuevo.php' => "<?php\n"]);
        $antes = $this->git($dir, ['rev-parse', 'main']);
        $item = $this->item('C', 'c-rama');

        $this->assertTrue($svc->autoMergeRetenidoPorPausaBC($item));
        $res = $this->runner($dir)->performMerge($item, $this->auto());

        $this->assertFalse($res['ok']);
        $this->assertSame($antes, $this->git($dir, ['rev-parse', 'main']));
    }
}
