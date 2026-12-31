<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * Item #4261 — un item pausado y reanudado por colisión vuelve a `aprobado_*` sin worker, pero su
 * terminal sigue viva: otra terminal no debe poder reclamarlo (caso #3127, wt-4 y wt-5).
 */
class ClaimNoDobleTrasColisionTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function live(string $sid, int $item, bool $finished, int $edad): void
    {
        \DB::table('settings')->updateOrInsert(
            ['key' => RoadmapCircuitoService::LIVE_PREFIX . $sid],
            ['value' => json_encode([
                'started_at' => time() - 600, 'heartbeat_at' => time() - $edad,
                'finished' => $finished, 'current_item' => $item,
            ])]
        );
    }

    public function test_terminal_viva_bloquea_y_al_terminar_o_morir_libera(): void
    {
        $item = RoadmapItem::create(['title' => 'Item reanudado ' . uniqid(), 'estado_aprobacion' => 'aprobado_irving', 'status' => 'pending']);
        $svc = new RoadmapCircuitoService();

        $this->live('wt-91', $item->id, false, 5);
        $this->assertTrue($svc->itemEnManoDeOtraTerminalViva($item->id, 'wt-92'));
        $this->assertFalse($svc->itemEnManoDeOtraTerminalViva($item->id, 'wt-91'), 'No se bloquea a sí misma.');
        $this->assertNull($svc->claimNextParalelo('wt-92', $item->id));
        $this->assertSame('aprobado_irving', $item->fresh()->estado_aprobacion);

        $this->live('wt-91', $item->id, true, 5);
        $this->assertFalse($svc->itemEnManoDeOtraTerminalViva($item->id, 'wt-92'));

        $this->live('wt-91', $item->id, false, 900);
        $this->assertFalse($svc->itemEnManoDeOtraTerminalViva($item->id, 'wt-92'));
    }
}
