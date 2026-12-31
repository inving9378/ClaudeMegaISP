<?php

namespace Tests\Feature\WarRoom;

use App\Models\User;
use App\Modules\Addons\WarRoom\Controllers\KpiController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Caché corta de KpiController::show (#3892): 60 s mes actual, 300 s meses cerrados; raw() no cachea. */
class KpiCacheTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'warroom.view', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = User::factory()->create();
        $u->givePermissionTo('warroom.view');
        $this->actingAs($u);
    }

    public function test_show_guarda_en_cache_con_la_clave_acordada(): void
    {
        $mes = now()->format('Y-m');
        Cache::forget("warroom.kpi.resumen.$mes");
        Cache::forget('warroom.kpi.resumen.2026-01');

        $this->getJson('/warroom/api/kpis/resumen')->assertOk();
        $this->getJson('/warroom/api/kpis/resumen/2026-01')->assertOk();

        $this->assertTrue(Cache::has("warroom.kpi.resumen.$mes"));
        $this->assertTrue(Cache::has('warroom.kpi.resumen.2026-01'));
    }

    public function test_segunda_peticion_sale_de_la_cache(): void
    {
        Cache::put('warroom.kpi.finanzas.2026-01', ['period_current' => 'desde-cache'], 300);

        $this->getJson('/warroom/api/kpis/finanzas/2026-01')
            ->assertOk()
            ->assertJsonPath('period_current', 'desde-cache');
    }

    public function test_raw_salta_la_cache(): void
    {
        Cache::put('warroom.kpi.finanzas.2026-01', ['period_current' => 'desde-cache'], 300);

        $r = app(KpiController::class)->raw('finanzas', '2026-01');

        $this->assertSame('2026-01', $r['period_current']);
    }
}
