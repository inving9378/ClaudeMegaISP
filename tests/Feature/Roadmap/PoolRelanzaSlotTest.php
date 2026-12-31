<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Console\CerrarVueltaCommand;
use App\Modules\Addons\Roadmap\Models\RoadmapItem;
use App\Modules\Addons\Roadmap\Services\RoadmapCircuitoService;
use App\Modules\Addons\Roadmap\Services\SupervisorService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Tests\CreatesApplication;

/** #3960 — el slot se relanza al instante tras el tope; con pausa no; auditorías se re-encolan. */
class PoolRelanzaSlotTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public static int $rondas = 0;

    private function log(): string
    {
        return config('circuito.pool.log_despacho');
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::$rondas = 0;
        // #4056 — log temporal: la prueba no escribe en el log real de despacho.
        $tmp = sys_get_temp_dir() . '/circuito-despacho-test-' . uniqid() . '.log';
        config(['circuito.pool.log_despacho' => $tmp]);
        // Scheduler de mentira: registra que se pidió la ronda, sin lanzar vueltas reales.
        Artisan::registerCommand(new class extends Command {
            protected $signature = 'circuito:scheduler';
            public function handle(): int { PoolRelanzaSlotTest::$rondas++; return 0; }
        });
    }

    public function test_tras_el_tope_se_pide_la_ronda_y_queda_slot_relanzado(): void
    {
        $this->assertSame(40, config('circuito.pool.max_iteraciones'));
        $svc = app(RoadmapCircuitoService::class);
        if ($svc->isPaused()) {
            $this->markTestSkipped('El circuito está en pausa en esta base.');
        }
        $antes = is_file($this->log()) ? strlen(file_get_contents($this->log())) : 0;
        Artisan::call('circuito:relanzar-slot', ['--sid' => 'wt-1', '--libre-desde' => time() - 3]);

        $this->assertSame(1, self::$rondas);
        $nuevo = substr(file_get_contents($this->log()), $antes);
        $this->assertMatchesRegularExpression('/slot_relanzado wt-1 libre_seg=\d+/', $nuevo);
        $this->assertArrayHasKey('wt-1', app(SupervisorService::class)->relanzoSegundosHoy());
    }

    public function test_con_pausa_no_relanza(): void
    {
        $svc = \Mockery::mock(RoadmapCircuitoService::class)->makePartial();
        $svc->shouldReceive('isPaused')->andReturn(true);
        $this->app->instance(RoadmapCircuitoService::class, $svc);

        Artisan::call('circuito:relanzar-slot', ['--sid' => 'wt-1']);

        $this->assertSame(0, self::$rondas);
    }

    public function test_auditoria_cortada_por_tiempo_tolera_mas_vueltas_vacias(): void
    {
        $aud = new RoadmapItem(['title' => 'Auditoría de completitud — módulo X (parte 1)']);
        $otro = new RoadmapItem(['title' => 'Cambiar un color']);

        $this->assertSame(CerrarVueltaCommand::FALLOS_ANTES_DE_BANDEJA_AUDITORIA, CerrarVueltaCommand::fallosAntesDeBandeja($aud));
        $this->assertSame(CerrarVueltaCommand::FALLOS_ANTES_DE_BANDEJA, CerrarVueltaCommand::fallosAntesDeBandeja($otro));
    }
}
