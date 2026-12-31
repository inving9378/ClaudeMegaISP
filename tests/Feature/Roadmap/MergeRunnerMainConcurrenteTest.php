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
 * Candado del item #9990345 (INCIDENTE REAL 2026-09-04): tres items quedaron `completado` con
 * `merge_commit` apuntando a commits que NUNCA llegaron a `main` — el checkout principal es
 * COMPARTIDO y otro proceso (una sesión interactiva) movió HEAD a otra rama justo antes de que
 * `MergeRunner::performMerge()` commiteara el merge, así que el commit resultante quedó colgado de
 * ESA rama en vez de main, aunque el runner reportó éxito.
 *
 * Corre `performMerge()` de verdad (git real), pero contra un repo temporal AISLADO — nunca contra
 * el checkout de este worktree — vía dos seams puramente de prueba, sin efecto en producción:
 *   · `workDir()` sobreescrito → apunta al repo temporal en vez de `base_path()`.
 *   · `regression()` sobreescrito → evita bootear `php artisan` (el repo temporal no es una app
 *     Laravel real); la lógica bajo prueba es la verificación de aterrizaje, no la de regresión.
 *   · `antesDeCommitParaPruebas()` → hook no-op en producción que este test usa para simular, en el
 *     punto exacto donde ocurrió el incidente, que otro proceso movió HEAD a otra rama.
 *
 * USA `DatabaseTransactions` + `CreatesApplication` (rollback al terminar cada test), mismo patrón
 * que `DependenciaGateDespachoTest`/`SubItemCommandDependeDeTest` — evita el `migrate:fresh --seed`
 * de `Tests\TestCase` y no ensucia la BD compartida de dev.
 */
class MergeRunnerMainConcurrenteTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;
    use CandadosMergeTemporales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarCandadosMergeTemporales(); // #2562: nunca el merge.lock real
    }

    private array $tmpDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpDirs as $dir) {
            $this->borrarRecursivo($dir);
        }
        $this->tmpDirs = [];

        parent::tearDown();
    }

    /** #4276 — main avanza durante la mezcla: el commit externo se conserva y el item vuelve a la fila. */
    public function test_si_main_avanza_durante_la_mezcla_no_se_pisa_y_el_item_vuelve_a_la_fila(): void
    {
        $dir = $this->crearRepoConRamaInteractiva();
        $externo = null;

        $item = RoadmapItem::create([
            'title' => 'Item de prueba #4276 '.uniqid(),
            'status' => 'pending',
            'estado_aprobacion' => 'en_progreso',
            'branch' => 'item-branch',
        ]);

        $runner = $this->runner($dir);
        $runner->interferencia = function () use ($dir, &$externo) {
            // Mezcla manual externa: un commit hijo de main movido con update-ref.
            $arbol = trim($this->git($dir, ['rev-parse', 'main^{tree}'])->getOutput());
            $main = trim($this->git($dir, ['rev-parse', 'main'])->getOutput());
            $externo = trim($this->git($dir, ['commit-tree', $arbol, '-p', $main, '-m', 'mezcla manual'])->getOutput());
            $this->git($dir, ['update-ref', 'refs/heads/main', $externo]);
        };

        $res = $runner->performMerge($item, $this->solicitudDePersona());

        $this->assertFalse($res['ok']);
        $this->assertFalse($res['escalado'] ?? true);
        $this->assertSame($externo, trim($this->git($dir, ['rev-parse', 'main'])->getOutput()), 'main no debe pisarse.');
        $this->assertSame('', trim($this->git($dir, ['status', '--porcelain'])->getOutput()), 'Sin cambios sin commitear.');

        $item->refresh();
        $this->assertNull($item->merge_commit);
        $this->assertContains('main_avanzo_durante_merge', array_column($item->log ?: [], 'evento'));
        $this->assertTrue((new RoadmapCircuitoService())->isMergeQueued($item->id), 'El item debe volver a la fila.');
    }

    /** Repo temporal: main + item-branch (a mergear) + rama-interactiva (archivo distinto, sin choque). */
    private function crearRepoConRamaInteractiva(): string
    {
        $dir = sys_get_temp_dir().'/mergerunner-test-'.uniqid();
        mkdir($dir, 0775, true);
        $this->tmpDirs[] = $dir;

        $this->git($dir, ['init', '-q', '-b', 'main']);
        $this->git($dir, ['config', 'user.email', 'test@merge-runner.local']);
        $this->git($dir, ['config', 'user.name', 'MergeRunner Test']);

        file_put_contents($dir.'/base.php', "<?php\n// base\n");
        $this->git($dir, ['add', 'base.php']);
        $this->git($dir, ['commit', '-q', '-m', 'base']);

        $this->git($dir, ['checkout', '-q', '-b', 'item-branch']);
        file_put_contents($dir.'/feature.php', "<?php\n// feature\n");
        $this->git($dir, ['add', 'feature.php']);
        $this->git($dir, ['commit', '-q', '-m', 'feature']);

        $this->git($dir, ['checkout', '-q', 'main']);
        $this->git($dir, ['checkout', '-q', '-b', 'rama-interactiva']);
        file_put_contents($dir.'/otro.php', "<?php\n// archivo distinto, sin choque con feature.php\n");
        $this->git($dir, ['add', 'otro.php']);
        $this->git($dir, ['commit', '-q', '-m', 'trabajo interactivo no relacionado']);

        $this->git($dir, ['checkout', '-q', 'main']);

        return $dir;
    }

    private function runner(string $dir): TestableMergeRunnerConcurrente
    {
        return new TestableMergeRunnerConcurrente($dir, new RoadmapCircuitoService(), new JarvisIndiceService());
    }

    private function git(string $dir, array $args): Process
    {
        $p = new Process(array_merge(['git'], $args), $dir);
        $p->setTimeout(30);
        $p->run();
        $this->assertTrue($p->isSuccessful(), "git ".implode(' ', $args)." falló: ".$p->getErrorOutput());

        return $p;
    }

    private function borrarRecursivo(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $it) {
            $it->isDir() ? @rmdir($it->getPathname()) : @unlink($it->getPathname());
        }
        @rmdir($dir);
    }
}

/**
 * Subclase SOLO de prueba: expone los 3 seams aditivos de `MergeRunner` (#9990345) sin cambiar
 * ninguna semántica del merge real — en producción esos seams son no-op / devuelven `base_path()`.
 */
class TestableMergeRunnerConcurrente extends MergeRunner
{
    /** @var callable|null */
    public $interferencia = null;

    public function __construct(private string $dir, RoadmapCircuitoService $svc, JarvisIndiceService $jarvisIndice)
    {
        parent::__construct($svc, $jarvisIndice);
    }

    protected function workDir(): string
    {
        return $this->dir;
    }

    /** #9990644 — mismo path que workDir(): syncCheckoutPrincipal() se autodesactiva (no-op). */
    protected function checkoutPrincipalPath(): string
    {
        return $this->dir;
    }

    /** Evita bootear `php artisan` (el repo temporal no es una app Laravel): stub siempre-OK. */
    protected function regression(): array
    {
        return ['ok' => true, 'detalle' => 'stub de prueba (#9990345)'];
    }

    protected function antesDeCommitParaPruebas(): void
    {
        if ($this->interferencia) {
            ($this->interferencia)();
        }
    }
}
