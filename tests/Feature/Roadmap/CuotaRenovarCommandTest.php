<?php

namespace Tests\Feature\Roadmap;

use App\Modules\Addons\Roadmap\Services\CuotaPlanService;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/** #1887 — la medición de cuota se renueva desde los registros de vuelta, sin vuelta ni IA. Sin BD. */
class CuotaRenovarCommandTest extends TestCase
{
    use CreatesApplication;

    private string $dir;
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/cuota-renovar-' . uniqid();
        mkdir($this->dir);
        $this->archivo = $this->dir . '/cuota.json';
        config(['circuito.cuota_plan.archivo' => $this->archivo, 'circuito.cuota_plan.logs_vueltas' => $this->dir]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function vuelta(float $uso): void
    {
        $evento = ['type' => 'rate_limit_event', 'rate_limit_info' => ['unifiedWindows' => [
            'five_hour' => ['utilization' => $uso, 'resetsAt' => now()->addHours(2)->timestamp],
        ]]];
        file_put_contents($this->dir . '/vuelta.jsonl', json_encode($evento) . "\n");
    }

    public function test_renueva_la_medicion_sin_vuelta(): void
    {
        $this->vuelta(0.42);
        $this->artisan('circuito:cuota-renovar')->assertExitCode(0);

        $c = app(CuotaPlanService::class)->leer();
        $this->assertSame(42, $c['cinco_horas']['pct']);
        $this->assertFalse($c['vieja']);
    }

    public function test_medicion_vigente_no_se_toca(): void
    {
        $this->vuelta(0.42);
        $this->artisan('circuito:cuota-renovar')->assertExitCode(0);
        $antes = file_get_contents($this->archivo);

        $this->vuelta(0.9);
        $this->artisan('circuito:cuota-renovar')->assertExitCode(0);
        $this->assertSame($antes, file_get_contents($this->archivo));
    }

    public function test_el_comando_esta_agendado(): void
    {
        $this->assertStringContainsString('circuito:cuota-renovar', implode("\n", array_map(
            fn ($e) => $e->command, app(\Illuminate\Console\Scheduling\Schedule::class)->events()
        )));
    }
}
