<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/** Item #4301 — el timeout de una vuelta no re-encola un item que otro slot vivo trabaja. */
class TimeoutReanudableNoDobleTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_timeout_no_reencola_si_otro_slot_vivo_lo_tiene(): void
    {
        $item = RoadmapItem::create([
            'title' => 'Doble reclamo ' . uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'en_progreso', 'worker_sid' => 'wt-91',
        ]);

        $exit = Artisan::call('circuito:parquear-timeout', ['item' => $item->id, '--sid' => 'wt-92']);
        $this->assertSame(0, $exit);
        $f = $item->fresh();
        $this->assertSame('en_progreso', $f->estado_aprobacion);
        $this->assertSame('wt-91', $f->worker_sid);
        $this->assertSame('timeout_no_reencolado_otro_slot_vivo', collect($f->log)->last()['evento']);
    }

    public function test_timeout_no_reencola_si_terminal_viva_lo_trae_como_current_item(): void
    {
        $item = RoadmapItem::create([
            'title' => 'Doble reclamo 2 ' . uniqid(), 'status' => 'pending',
            'estado_aprobacion' => 'en_progreso', 'worker_sid' => null,
        ]);
        \DB::table('settings')->updateOrInsert(
            ['key' => RoadmapCircuitoService::LIVE_PREFIX . 'wt-91'],
            ['value' => json_encode(['started_at' => time() - 60, 'heartbeat_at' => time() - 5, 'finished' => false, 'current_item' => $item->id])]
        );

        Artisan::call('circuito:parquear-timeout', ['item' => $item->id, '--sid' => 'wt-92']);
        $this->assertSame('en_progreso', $item->fresh()->estado_aprobacion);
    }
}
