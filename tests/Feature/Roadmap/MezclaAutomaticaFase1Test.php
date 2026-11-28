<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisIndiceService;
use App\Modules\Addons\Roadmap\Services\MergeRunner;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/** #1724 — fase 1 de la mezcla automática a dev: candados, interruptor de A y registro por mezcla. */
class MezclaAutomaticaFase1Test extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function item(string $nivel, string $modulo = 'Roadmap'): RoadmapItem
    {
        return RoadmapItem::create([
            'title' => 'Prueba fase1 ' . uniqid(), 'status' => 'pending', 'modulo' => $modulo,
            'estado_aprobacion' => 'aprobado_revisor', 'nivel_riesgo' => $nivel,
        ]);
    }

    private function svc(): RoadmapCircuitoService
    {
        return app(RoadmapCircuitoService::class);
    }

    public function test_a_sin_migracion_pasa(): void
    {
        $this->assertNull($this->svc()->candadoFase1($this->item('A'), ['app/Foo.php', 'resources/js/x.vue']));
    }

    public function test_a_con_migracion_permiso_o_seguridad_no_pasa(): void
    {
        $i = $this->item('A');
        foreach ([
            'database/migrations/2026_11_18_x.php', 'config/route_permission.php',
            'app/Services/Security/PasswordService.php', 'app/Modules/Core/Auth/Controllers/LoginController.php',
        ] as $f) {
            $this->assertNotNull($this->svc()->candadoFase1($i, ['app/Foo.php', $f]), $f);
        }
        $this->assertNotNull($this->svc()->candadoFase1($this->item('A', 'Seguridad'), ['app/Foo.php']));
        $this->assertNotNull($this->svc()->candadoFase1($this->item('A', 'GestionRed'), ['app/Foo.php']));
    }

    public function test_b_no_pasa_en_fase_1_y_si_con_el_interruptor_de_fase_2(): void
    {
        $b = $this->item('B');
        $this->assertNotNull($this->svc()->candadoFase1($b, ['app/Foo.php']));
        config(['circuito.jarvis.automerge.nivel_b.enabled' => true]);
        $this->assertNull($this->svc()->candadoFase1($b, ['app/Foo.php']));
    }

    public function test_el_interruptor_de_a_pausa_y_no_afecta_a_b_c(): void
    {
        $svc = $this->svc();
        $a = $this->item('A');
        $this->assertFalse($svc->autoMergeRetenidoPorPausaBC($a));

        $this->assertSame(0, Artisan::call('circuito:automerge-bc', [
            'accion' => 'pausar', '--nivel' => 'a', '--motivo' => 'prueba', '--quien' => 'test',
        ]));
        $this->assertTrue($svc->autoMergeAPausado());
        $this->assertTrue($svc->autoMergeRetenidoPorPausaBC($a));
        $this->assertSame('test', $svc->autoMergeBCPausaDetalle('a')['por']);

        Artisan::call('circuito:automerge-bc', ['accion' => 'reanudar', '--nivel' => 'a', '--motivo' => 'p', '--quien' => 't']);
        $this->assertFalse($svc->autoMergeRetenidoPorPausaBC($a));
    }

    public function test_el_registro_de_la_mezcla_queda_en_el_log_del_item(): void
    {
        $i = $this->item('A');
        $r = new MergeRunner($this->svc(), new JarvisIndiceService());
        $m = new \ReflectionMethod($r, 'markMerged');
        $m->setAccessible(true);
        $m->invoke($r, $i, 'abc123', 'circuito/item-x', ['by' => 'jarvis', 'trigger' => 'auto'], 'OK');

        $reg = collect($i->fresh()->log)->firstWhere('evento', 'merge_registro');
        $this->assertSame('abc123', $reg['merge_commit']);
        $this->assertStringStartsWith('regla-automatica:nivel-A', $reg['aprobado_por']);
        $this->assertSame('ok', $reg['resultado']);
    }
}
