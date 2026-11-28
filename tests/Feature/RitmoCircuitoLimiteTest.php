<?php

namespace Tests\Feature;

use App\Modules\Addons\Roadmap\Services\RitmoCircuitoService;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

class RitmoCircuitoLimiteTest extends TestCase
{
    use CreatesApplication;

    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archivo = sys_get_temp_dir() . '/cuota-plan-test-' . getmypid() . '.json';
        @unlink($this->archivo);
        config(['circuito.cuota_plan.archivo' => $this->archivo, 'circuito.paralelismo' => 6]);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    private function medir(int $haceMinutos, float $pctSemana): void
    {
        file_put_contents($this->archivo, json_encode([
            'medido_at'   => now()->subMinutes($haceMinutos)->timestamp,
            'rate_limits' => ['seven_day' => ['used_percentage' => $pctSemana, 'resets_at' => now()->addDays(3)->timestamp]],
        ]));
    }

    public function test_medicion_vieja_pero_menor_a_24h_se_usa(): void
    {
        $this->medir(5 * 60, 30);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('normal', $l['motivo']);
        $this->assertSame(6, $l['max']);
        $this->assertSame(30, $l['semana']);
    }

    public function test_medicion_vieja_de_mas_de_24h_cae_a_sin_medicion(): void
    {
        $this->medir(25 * 60, 30);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('sin_medicion', $l['motivo']);
        $this->assertSame(4, $l['max']);
    }

    public function test_sin_medicion_son_4_terminales(): void
    {
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('sin_medicion', $l['motivo']);
        $this->assertSame(RitmoCircuitoService::SIN_MEDICION, $l['max']);
    }

    public function test_cuota_mayor_a_80_da_cero_terminales_aunque_la_medicion_sea_vieja(): void
    {
        $this->medir(3 * 60, 85);
        $l = app(RitmoCircuitoService::class)->limite();
        $this->assertSame('cuota_alta', $l['motivo']);
        $this->assertSame(0, $l['max']);
    }
}
