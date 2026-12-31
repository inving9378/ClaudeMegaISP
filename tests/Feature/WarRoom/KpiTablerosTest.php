<?php

namespace Tests\Feature\WarRoom;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Los 7 tableros de KPIs del War Room (KpiController::show/raw) contra la base de pruebas.
 * Prueba el comportamiento actual, sin datos reales: usuario inventado con warroom.view.
 */
class KpiTablerosTest extends TestCase
{
    use DatabaseTransactions;

    private const CLAVES = [
        'resumen'     => ['period_current', 'period_previous', 'ingresos', 'clientes_nuevos'],
        'finanzas'    => ['period_current', 'period_previous', 'mrr', 'tasa_cobro', 'cartera_vencida'],
        'operaciones' => ['period_current', 'period_previous', 'tickets', 'tickets_pendientes', 'tickets_cerrados'],
        'ventas'      => ['period_current', 'period_previous', 'clientes_nuevos', 'comisiones', 'weekly_series'],
        'red'         => ['period_current', 'period_previous', 'clientes_activos', 'ppoe_activos', 'olt_uso'],
        'marketing'   => ['period_current', 'period_previous', 'mensajes_enviados', 'campanias_activas', 'leads_captados'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'warroom.view', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $u = User::factory()->create();
        $u->givePermissionTo('warroom.view');
        $this->actingAs($u);
    }

    public function test_cada_vista_responde_200_con_su_estructura(): void
    {
        foreach (self::CLAVES as $vista => $claves) {
            $r = $this->getJson("/warroom/api/kpis/$vista/2026-11");
            $r->assertOk();
            foreach ($claves as $k) {
                $this->assertArrayHasKey($k, $r->json(), "vista $vista sin clave $k");
            }
            $this->assertSame('2026-11', $r->json('period_current'), $vista);
            $this->assertSame('2026-10', $r->json('period_previous'), $vista);
        }
    }

    public function test_talento_responde_200_con_estructura_o_marca_no_disponible(): void
    {
        $r = $this->getJson('/warroom/api/kpis/talento/2026-11');
        $r->assertOk();
        $j = $r->json();
        if (($j['available'] ?? true) === false) {
            $this->assertSame(['available' => false], $j);
            return;
        }
        foreach (['period_current', 'active_colaboradores', 'orders_today', 'alerts', 'top_performers'] as $k) {
            $this->assertArrayHasKey($k, $j);
        }
    }

    public function test_sin_periodo_usa_el_mes_actual(): void
    {
        $this->getJson('/warroom/api/kpis/resumen')
            ->assertOk()
            ->assertJsonPath('period_current', now()->format('Y-m'));
    }

    public function test_vista_invalida_da_404(): void
    {
        $this->getJson('/warroom/api/kpis/inexistente/2026-11')->assertNotFound();
    }
}
