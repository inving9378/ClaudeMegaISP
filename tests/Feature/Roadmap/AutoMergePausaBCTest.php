<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\JarvisIndiceService;
use App\Modules\Addons\Roadmap\Services\JarvisService;
use App\Modules\Addons\Roadmap\Services\MergeRunner;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/**
 * Candado de #1391: con `circuito:automerge-bc pausar`, ningún camino automático integra un item que
 * no sea nivel A (merge-runner, auto-merge de Jarvis, `circuito:integrar` con y sin --force); solo la
 * solicitud de una persona desde la Torre pasa. Los items A no cambian.
 *
 * Las ramas son inventadas: la pausa va ANTES de tocar git, así que un item retenido nunca llega al
 * «la rama no existe»; uno que pasa la pausa sí llega, y eso prueba que no lo frenó.
 */
class AutoMergePausaBCTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PAUSA = 'B y C en pausa';

    private function item(?string $nivel): RoadmapItem
    {
        return RoadmapItem::create([
            'title' => 'Prueba pausa B/C ' . uniqid(),
            'status' => 'pending',
            'estado_aprobacion' => 'aprobado_revisor',
            'nivel_riesgo' => $nivel,
            'branch' => 'circuito/item-prueba-' . uniqid(),
        ]);
    }

    private function pausar(bool $si): void
    {
        $this->assertSame(0, Artisan::call('circuito:automerge-bc', [
            'accion' => $si ? 'pausar' : 'reanudar', '--motivo' => 'prueba', '--quien' => 'test',
        ]));
    }

    private function runner(): MergeRunner
    {
        return new MergeRunner(app(RoadmapCircuitoService::class), new JarvisIndiceService());
    }

    public function test_el_comando_pone_y_quita_la_pausa_y_exige_motivo(): void
    {
        $svc = app(RoadmapCircuitoService::class);

        $this->pausar(true);
        $this->assertTrue($svc->autoMergeBCPausado());
        $this->assertSame('test', $svc->autoMergeBCPausaDetalle()['por']);

        $this->pausar(false);
        $this->assertFalse($svc->autoMergeBCPausado());

        $this->assertSame(1, Artisan::call('circuito:automerge-bc', ['accion' => 'pausar']), 'Sin --motivo no se mueve.');
        $this->assertFalse($svc->autoMergeBCPausado());
    }

    public function test_el_merge_runner_retiene_b_c_y_sin_nivel_pero_no_a(): void
    {
        $this->pausar(true);
        $auto = ['by' => 'jarvis', 'trigger' => 'auto'];

        foreach (['B', 'C', null] as $nivel) {
            $i = $this->item($nivel);
            $r = $this->runner()->performMerge($i, $auto);
            $this->assertFalse($r['ok']);
            $this->assertStringContainsString(self::PAUSA, $r['salida'], "Nivel " . ($nivel ?? 'sin nivel') . ' debió retenerse.');
            $this->assertFalse($r['escalado']);
            $i->refresh();
            $this->assertTrue((bool) $i->esperando_merge_irving);
            $this->assertTrue((bool) $i->excluir_pool_automatico);
            $this->assertSame('aprobado_revisor', $i->estado_aprobacion, 'La pausa no cambia ni asciende el estado.');
        }

        $a = $this->item('A');
        $r = $this->runner()->performMerge($a, $auto);
        $this->assertStringNotContainsString(self::PAUSA, $r['salida']);
        $this->assertStringContainsString('no existe localmente', $r['salida'], 'El A siguió su camino normal.');
    }

    public function test_solo_la_persona_desde_la_torre_pasa_la_pausa(): void
    {
        $this->pausar(true);

        $torre = $this->runner()->performMerge($this->item('B'), ['by' => 'irving:prueba', 'trigger' => 'boton']);
        $this->assertStringNotContainsString(self::PAUSA, $torre['salida']);
        $this->assertStringContainsString('no existe localmente', $torre['salida']);

        // `circuito:integrar --force` encola 'boton' con by='boton': es consola, no una persona en la Torre.
        $consola = $this->runner()->performMerge($this->item('B'), ['by' => 'boton', 'trigger' => 'boton']);
        $this->assertStringContainsString(self::PAUSA, $consola['salida']);
    }

    public function test_jarvis_no_elige_b_ni_c_con_la_pausa(): void
    {
        $jarvis = app(JarvisService::class);
        $b = $this->item('B');

        $this->pausar(true);
        $e = $jarvis->elegibleAutoMerge($b);
        $this->assertFalse($e['elegible']);
        $this->assertStringContainsString(self::PAUSA, $e['motivo']);
        $this->assertStringContainsString(self::PAUSA, $jarvis->elegibleAutoMerge($this->item('C'))['motivo']);
        $this->assertStringNotContainsString(self::PAUSA, $jarvis->elegibleAutoMerge($this->item('A'))['motivo']);

        $this->pausar(false);
        $this->assertStringNotContainsString(self::PAUSA, $jarvis->elegibleAutoMerge($b)['motivo']);
    }

    public function test_circuito_integrar_no_encola_b_con_la_pausa_ni_con_force(): void
    {
        $svc = app(RoadmapCircuitoService::class);
        $this->pausar(true);
        $b = $this->item('B');

        Artisan::call('circuito:integrar', ['id' => $b->id]);
        $this->assertFalse($svc->isMergeQueued($b->id), 'La vuelta de una terminal no encola un B en pausa.');

        $this->assertSame(1, Artisan::call('circuito:integrar', ['id' => $b->id, '--force' => true]));
        $this->assertFalse($svc->isMergeQueued($b->id), 'Tampoco desde consola con --force.');
    }
}
