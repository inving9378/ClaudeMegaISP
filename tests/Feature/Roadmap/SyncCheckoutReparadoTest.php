<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\JarvisIndiceService;
use App\Modules\Addons\Roadmap\Services\MergeRunner;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;

/** #4177 — el checkout principal atrasado (árbol del primer padre de un merge) se repara solo. */
class SyncCheckoutReparadoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $d) {
            (new Process(['rm', '-rf', $d]))->run();
        }
        parent::tearDown();
    }

    private function git(string $dir, array $a): string
    {
        $p = new Process(array_merge(['git'], $a), $dir);
        $p->run();
        $this->assertTrue($p->isSuccessful(), implode(' ', $a).': '.$p->getErrorOutput());

        return trim($p->getOutput());
    }

    /** main con un merge --no-ff; el checkout queda en el árbol del padre (como tras el bug). */
    private function repoAtrasado(): array
    {
        $principal = sys_get_temp_dir().'/reparado-principal-'.uniqid();
        $work = sys_get_temp_dir().'/reparado-work-'.uniqid();
        $this->tmp = [$principal, $work];
        mkdir($principal, 0775, true);
        $this->git($principal, ['init', '-q', '-b', 'main']);
        $this->git($principal, ['config', 'user.email', 't@t.local']);
        $this->git($principal, ['config', 'user.name', 'T']);
        file_put_contents($principal.'/base.php', "base\n");
        $this->git($principal, ['add', 'base.php']);
        $this->git($principal, ['commit', '-q', '-m', 'base']);
        $this->git($principal, ['checkout', '-q', '-b', 'rama']);
        file_put_contents($principal.'/nuevo.php', "nuevo\n");
        $this->git($principal, ['add', 'nuevo.php']);
        $this->git($principal, ['commit', '-q', '-m', 'nuevo']);
        $this->git($principal, ['checkout', '-q', 'main']);
        file_put_contents($principal.'/otro.php', "otro\n");
        $this->git($principal, ['add', 'otro.php']);
        $this->git($principal, ['commit', '-q', '-m', 'otro']);
        $this->git($principal, ['merge', '-q', '--no-ff', 'rama', '-m', 'merge']);
        $this->git($principal, ['worktree', 'add', '-q', '--detach', $work, 'main']);
        // Estado del bug: HEAD avanzó pero índice y disco quedaron en el primer padre.
        $this->git($principal, ['read-tree', '-u', '-m', 'HEAD', 'HEAD^1']);

        return [$principal, $work];
    }

    private function runner(string $work, string $principal): MergeRunner
    {
        return new class($work, $principal, new RoadmapCircuitoService(), new JarvisIndiceService()) extends MergeRunner {
            public function __construct(private string $w, private string $p, RoadmapCircuitoService $s, JarvisIndiceService $j)
            {
                parent::__construct($s, $j);
            }

            protected function workDir(): string
            {
                return $this->w;
            }

            protected function checkoutPrincipalPath(): string
            {
                return $this->p;
            }
        };
    }

    public function test_checkout_con_el_arbol_del_padre_se_repara(): void
    {
        [$principal, $work] = $this->repoAtrasado();
        $this->assertFileDoesNotExist($principal.'/nuevo.php');

        $this->assertTrue($this->runner($work, $principal)->repararCheckoutPrincipal());

        $this->assertFileExists($principal.'/nuevo.php');
        $this->assertSame('', $this->git($principal, ['status', '--porcelain']));
    }

    public function test_checkout_con_edicion_ajena_no_se_toca(): void
    {
        [$principal, $work] = $this->repoAtrasado();
        file_put_contents($principal.'/base.php', "editado a mano\n");

        $this->assertFalse($this->runner($work, $principal)->repararCheckoutPrincipal());

        $this->assertFileDoesNotExist($principal.'/nuevo.php');
        $this->assertSame("editado a mano\n", file_get_contents($principal.'/base.php'));
    }

    public function test_checkout_al_dia_no_hace_nada(): void
    {
        [$principal, $work] = $this->repoAtrasado();
        $this->git($principal, ['read-tree', '-u', '-m', 'HEAD^1', 'HEAD']);

        $this->assertFalse($this->runner($work, $principal)->repararCheckoutPrincipal());
    }
}
