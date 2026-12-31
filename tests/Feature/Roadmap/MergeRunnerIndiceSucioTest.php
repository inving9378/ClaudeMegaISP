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
 * #4426 — un archivo «A» (en el índice) que quedó en la carpeta del mezclador tras una fusión previa
 * no debe dar un falso «Conflicto»: la carpeta se deja idéntica a su HEAD antes de fusionar.
 */
class MergeRunnerIndiceSucioTest extends TestCase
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

    public function test_archivo_a_suelto_en_la_carpeta_no_da_conflicto(): void
    {
        $repo = sys_get_temp_dir().'/mr-indice-'.uniqid();
        mkdir($repo, 0775, true);
        $this->tmpDirs[] = $repo;
        $this->git($repo, ['init', '-q', '-b', 'main']);
        $this->git($repo, ['config', 'user.email', 't@t.local']);
        $this->git($repo, ['config', 'user.name', 'T']);
        file_put_contents($repo.'/base.php', "<?php\n");
        $this->git($repo, ['add', 'base.php']);
        $this->git($repo, ['commit', '-q', '-m', 'base']);
        $this->git($repo, ['checkout', '-q', '-b', 'item-branch']);
        file_put_contents($repo.'/feature.php', "<?php\n// feature\n");
        $this->git($repo, ['add', 'feature.php']);
        $this->git($repo, ['commit', '-q', '-m', 'feature']);
        $this->git($repo, ['checkout', '-q', 'main']);

        $work = sys_get_temp_dir().'/mr-indice-work-'.uniqid();
        $this->tmpDirs[] = $work;
        $this->git($repo, ['worktree', 'add', '-q', '--detach', $work, 'main']);

        // Resto de una fusión previa: mismo archivo que trae la rama, ya en el índice («A»).
        file_put_contents($work.'/feature.php', "<?php\n// feature\n");
        $this->git($work, ['add', 'feature.php']);
        $this->assertStringContainsString('A  feature.php', $this->git($work, ['status', '--porcelain'])->getOutput());

        $item = RoadmapItem::create([
            'title' => 'Item prueba #4426 '.uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'en_progreso', 'branch' => 'item-branch',
        ]);
        $res = (new MergeRunnerIndiceSucioStub($work, new RoadmapCircuitoService(), new JarvisIndiceService()))
            ->performMerge($item, ['trigger' => 'boton', 'by' => 'irving:test']);

        $this->assertStringNotContainsString('Conflicto', $res['salida'] ?? '');
        $this->assertTrue($res['ok'] ?? false, 'Debía fusionar: '.($res['salida'] ?? ''));
    }

    private function git(string $dir, array $args): Process
    {
        $p = new Process(array_merge(['git'], $args), $dir);
        $p->run();
        $this->assertTrue($p->isSuccessful(), 'git '.implode(' ', $args).': '.$p->getErrorOutput());

        return $p;
    }
}

class MergeRunnerIndiceSucioStub extends MergeRunner
{
    public function __construct(private string $dir, RoadmapCircuitoService $svc, JarvisIndiceService $j)
    {
        parent::__construct($svc, $j);
    }

    protected function workDir(): string
    {
        return $this->dir;
    }

    protected function checkoutPrincipalPath(): string
    {
        return $this->dir;
    }

    protected function regression(): array
    {
        return ['ok' => true, 'detalle' => 'stub'];
    }
}
