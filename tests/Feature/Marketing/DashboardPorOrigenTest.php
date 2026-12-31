<?php

namespace Tests\Feature\Marketing;

use App\Models\Marketing\LeadSource;
use App\Modules\Addons\Marketing\Services\Dashboard\DashboardMarketingService;
use Illuminate\Support\Str;
use Tests\Feature\Marketing\Fase1\Backend\Concerns\EscenarioBackendFase1;

/** GET /api/marketing/dashboard/por-origen: leads, calificados, convertidos y tasas por origen. */
class DashboardPorOrigenTest extends MarketingTestCase
{
    use EscenarioBackendFase1;

    private function origen(int $empresaId, string $nombre): LeadSource
    {
        return LeadSource::create(['company_id' => $empresaId, 'code' => 'o-' . Str::lower(Str::random(8)), 'name' => $nombre]);
    }

    public function test_cuenta_por_origen_con_tasas_y_aislamiento(): void
    {
        $e = (int) $this->crearEmpresa()->id;
        $otra = (int) $this->crearEmpresa()->id;
        $web = $this->origen($e, 'Formulario web');
        $wa = $this->origen($e, 'WhatsApp');

        $this->crearLead($e, 'new', '2026-11-02 10:00:00', ['source_id' => $web->id]);
        $this->crearLead($e, 'qualified', '2026-11-03 10:00:00', ['source_id' => $web->id]);
        $this->crearLead($e, 'won', '2026-11-04 10:00:00', ['source_id' => $web->id]);
        $this->crearLead($e, 'lost', '2026-11-05 10:00:00', ['source_id' => $web->id]);
        $this->crearLead($e, 'won', '2026-11-06 10:00:00', ['source_id' => $wa->id]);
        $this->crearLead($e, 'new', '2026-11-07 10:00:00');
        $this->crearLead($e, 'won', '2026-11-08 10:00:00', ['source_id' => $web->id])->delete(); // borrado: no cuenta
        $this->crearLead($e, 'won', '2026-10-31 23:00:00', ['source_id' => $web->id]);           // otro mes
        $this->crearLead($otra, 'won', '2026-11-09 10:00:00');                                    // otra empresa

        $r = app(DashboardMarketingService::class)->porOrigen($e, '2026-11');

        $this->assertTrue($r['ok']);
        $this->assertSame(['Formulario web', 'WhatsApp', 'Sin origen'], array_column($r['data'], 'origen'));
        $this->assertSame(
            ['leads' => 4, 'calificados' => 2, 'convertidos' => 1, 'tasa_calificados' => 50.0, 'tasa_conversion' => 25.0],
            array_intersect_key($r['data'][0], array_flip(['leads', 'calificados', 'convertidos', 'tasa_calificados', 'tasa_conversion']))
        );
        $this->assertSame(100.0, $r['data'][1]['tasa_conversion']);
        $this->assertNull($r['data'][2]['origen_id']);
        $this->assertSame(['leads' => 6, 'calificados' => 3, 'convertidos' => 2], $r['total']);
    }

    public function test_mes_sin_leads(): void
    {
        $r = app(DashboardMarketingService::class)->porOrigen((int) $this->crearEmpresa()->id, '2026-11');

        $this->assertSame([], $r['data']);
        $this->assertSame(['leads' => 0, 'calificados' => 0, 'convertidos' => 0], $r['total']);
    }

    public function test_endpoint_usa_la_empresa_principal_y_valida_el_mes(): void
    {
        $admin = $this->adminMeganet();

        $this->actingAs($admin)->getJson('/api/marketing/dashboard/por-origen?mes=2026-11')
            ->assertOk()->assertJsonPath('ok', true)->assertJsonStructure(['data', 'total', 'periodo']);
        $this->actingAs($admin)->getJson('/api/marketing/dashboard/por-origen?mes=basura')->assertStatus(422);
    }
}
