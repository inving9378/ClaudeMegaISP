<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\Channel;
use App\Models\Marketing\Publication;
use App\Modules\Addons\Marketing\Jobs\PublishPostJob;
use Illuminate\Support\Facades\Queue;

/**
 * marketing:publish-due: las publicaciones en cola vencidas se despachan; las futuras no.
 * Datos inventados dentro de la transacción de la prueba (se deshacen al terminar).
 */
class PublicarPendientesCommandTest extends MarketingTestCase
{
    private Channel $canal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->canal = Channel::create(['code' => 'prueba_' . uniqid(), 'name' => 'Canal de prueba', 'active' => true]);
    }

    private function pub(string $status, $scheduledFor, $scheduledAt = null): Publication
    {
        return Publication::create([
            'company_id'    => 1,
            'channel_id'    => $this->canal->id,
            'caption'       => 'Texto inventado',
            'status'        => $status,
            'scheduled_at'  => $scheduledAt ?? now(),
            'scheduled_for' => $scheduledFor,
        ]);
    }

    public function test_despacha_vencidas_y_sin_fecha_pero_no_futuras_ni_otros_estados(): void
    {
        Queue::fake();
        $vencida = $this->pub('queued', now()->subMinutes(5));
        $sinFecha = $this->pub('queued', null);
        $futura = $this->pub('queued', now()->addHours(2));
        $borrador = $this->pub('draft', now()->subMinutes(5));

        $this->artisan('marketing:publish-due')->assertExitCode(0);

        Queue::assertPushed(PublishPostJob::class, 2);
        Queue::assertPushed(PublishPostJob::class, fn ($j) => $j->pub->id === $vencida->id);
        Queue::assertPushed(PublishPostJob::class, fn ($j) => $j->pub->id === $sinFecha->id);
        Queue::assertNotPushed(PublishPostJob::class, fn ($j) => in_array($j->pub->id, [$futura->id, $borrador->id], true));
    }

    public function test_una_futura_se_despacha_cuando_llega_su_hora(): void
    {
        Queue::fake();
        $this->pub('queued', now()->addMinutes(10));

        $this->artisan('marketing:publish-due');
        Queue::assertNothingPushed();

        $this->travel(11)->minutes();
        $this->artisan('marketing:publish-due');
        Queue::assertPushed(PublishPostJob::class, 1);
    }

    public function test_dos_corridas_seguidas_encolan_una_sola_vez(): void
    {
        Queue::fake();
        $this->pub('queued', now()->subMinute());

        $this->artisan('marketing:publish-due');
        $this->artisan('marketing:publish-due');

        // El comando la marca 'publishing' al despacharla: la segunda corrida ya no la ve en 'queued'.
        Queue::assertPushed(PublishPostJob::class, 1);
    }
}
