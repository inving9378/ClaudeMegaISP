<?php

namespace Tests\Feature\Roadmap;

use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #4177 — en performMerge() el sync del checkout principal va ANTES de markMerged(). */
class MergeRunnerSyncAntesDeMarcarTest extends TestCase
{
    use CreatesApplication;

    public function test_el_sync_precede_a_markmerged_en_performmerge(): void
    {
        $src = file_get_contents(base_path('app/Modules/Addons/Roadmap/Services/MergeRunner.php'));
        $perform = substr($src, strpos($src, 'public function performMerge'));
        $sync = strpos($perform, '$this->syncCheckoutPrincipal($sha, $shaAnterior)');
        $marca = strpos($perform, '$this->markMerged($item, $sha, $branch, $req');
        $this->assertNotFalse($sync);
        $this->assertNotFalse($marca);
        $this->assertLessThan($marca, $sync, 'syncCheckoutPrincipal debe correr antes de markMerged.');
    }
}
