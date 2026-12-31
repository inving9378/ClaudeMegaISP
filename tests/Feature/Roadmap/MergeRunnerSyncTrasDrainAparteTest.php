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
 * #4126 — todo merge que avanza `main` debe terminar sincronizando el checkout principal:
 *  - aunque markMerged() lance (el drain aparte / item B no debe dejar archivos viejos);
 *  - en el camino idempotente «la rama ya estaba en main» (un drain anterior murió tras update-ref).
 */
class MergeRunnerSyncTrasDrainAparteTest extends TestCase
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

    public function test_si_markmerged_lanza_el_checkout_principal_igual_se_sincroniza(): void
    {
        [$principal, $workDir] = $this->repo();
        $item = $this->item();
        $runner = new TestableRunnerSync4126($workDir, $principal, new RoadmapCircuitoService(), new JarvisIndiceService(), true);

        try {
            $runner->performMerge($item, $this->solicitudDePersona());
            $this->fail('Debía propagar la excepción de markMerged.');
        } catch (\RuntimeException $e) {
            $this->assertSame('markMerged roto', $e->getMessage());
        }

        $this->assertFileExists($principal.'/feature.php');
        $this->assertSame($this->shaDe($principal), $this->shaDe($workDir, 'main'));
    }

    public function test_rama_ya_en_main_con_checkout_principal_atrasado_se_sincroniza(): void
    {
        [$principal, $workDir] = $this->repo();
        // Simula un drain que murió tras update-ref: main avanzó, el checkout principal no.
        $this->git($workDir, ['checkout', '-q', '--detach', 'main']);
        $this->git($workDir, ['merge', '-q', '--no-ff', '-m', 'merge item', 'item-branch']);
        $sha = trim($this->git($workDir, ['rev-parse', 'HEAD'])->getOutput());
        $this->git($workDir, ['update-ref', 'refs/heads/main', $sha]);
        $this->assertFileDoesNotExist($principal.'/feature.php');

        $item = $this->item();
        $item->merge_commit = $sha;
        $item->save();
        $runner = new TestableRunnerSync4126($workDir, $principal, new RoadmapCircuitoService(), new JarvisIndiceService(), false);
        $res = $runner->performMerge($item, $this->solicitudDePersona());

        $this->assertTrue($res['ok'] ?? false, $res['salida'] ?? '');
        $this->assertFileExists($principal.'/feature.php');
        $this->assertSame('', trim($this->git($principal, ['status', '--porcelain'])->getOutput()));
    }

    private function item(): RoadmapItem
    {
        $item = RoadmapItem::create([
            'title' => 'Item de prueba #4126 '.uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'en_progreso', 'branch' => 'item-branch',
        ]);
        // El repo de prueba se arma antes que el item: se fecha el alta antes de la punta de la rama
        // para que la guarda de «rama heredada» no la rechace.
        $item->forceFill(['created_at' => now()->subDay()])->save();

        return $item;
    }

    private function shaDe(string $dir, string $ref = 'HEAD'): string
    {
        return trim($this->git($dir, ['rev-parse', $ref])->getOutput());
    }

    private function repo(): array
    {
        $principal = sys_get_temp_dir().'/mr4126-principal-'.uniqid();
        mkdir($principal, 0775, true);
        $this->tmpDirs[] = $principal;
        $this->git($principal, ['init', '-q', '-b', 'main']);
        $this->git($principal, ['config', 'user.email', 't@merge-runner.local']);
        $this->git($principal, ['config', 'user.name', 'MergeRunner Test']);
        file_put_contents($principal.'/base.php', "<?php\n// base\n");
        $this->git($principal, ['add', 'base.php']);
        $this->git($principal, ['commit', '-q', '-m', 'base']);
        $this->git($principal, ['checkout', '-q', '-b', 'item-branch']);
        file_put_contents($principal.'/feature.php', "<?php\n// feature\n");
        $this->git($principal, ['add', 'feature.php']);
        $this->git($principal, ['commit', '-q', '-m', 'feature']);
        $this->git($principal, ['checkout', '-q', 'main']);
        $workDir = sys_get_temp_dir().'/mr4126-work-'.uniqid();
        $this->tmpDirs[] = $workDir;
        $this->git($principal, ['worktree', 'add', '-q', '--detach', $workDir, 'main']);
        $this->git($workDir, ['config', 'user.email', 't@merge-runner.local']);
        $this->git($workDir, ['config', 'user.name', 'MergeRunner Test']);

        return [$principal, $workDir];
    }

    private function git(string $dir, array $args): Process
    {
        $p = new Process(array_merge(['git'], $args), $dir);
        $p->setTimeout(30);
        $p->run();
        $this->assertTrue($p->isSuccessful(), 'git '.implode(' ', $args).': '.$p->getErrorOutput());

        return $p;
    }
}

class TestableRunnerSync4126 extends MergeRunner
{
    public function __construct(
        private string $w, private string $p, RoadmapCircuitoService $svc, JarvisIndiceService $j, private bool $romper
    ) {
        parent::__construct($svc, $j);
    }

    protected function workDir(): string { return $this->w; }

    protected function checkoutPrincipalPath(): string { return $this->p; }

    protected function regression(): array { return ['ok' => true, 'detalle' => 'stub']; }

    protected function markMerged(RoadmapItem $item, string $sha, string $branch, array $req = [], string $pruebas = ''): void
    {
        if ($this->romper) {
            throw new \RuntimeException('markMerged roto');
        }
        parent::markMerged($item, $sha, $branch, $req, $pruebas ?: 'n/a');
    }
}
