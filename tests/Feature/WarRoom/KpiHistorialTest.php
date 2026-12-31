<?php

namespace Tests\Feature\WarRoom;

use App\Models\User;
use App\Modules\Addons\WarRoom\Models\KpiSnapshot;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** Item #3886: histórico de la métrica principal por vista, leído de los snapshots. Datos inventados. */
class KpiHistorialTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_devuelve_los_ultimos_6_snapshots_en_orden_y_los_que_haya(): void
    {
        $this->actingAs($this->usuarioConPermiso());
        KpiSnapshot::query()->delete();

        $this->getJson('/warroom/api/kpis/resumen/historial')->assertOk()->assertJsonCount(0, 'puntos');

        foreach (range(1, 8) as $m) {
            KpiSnapshot::create([
                'period' => sprintf('2026-%02d', $m), 'snapshot_at' => now(),
                'kpis'   => ['resumen' => ['ingresos' => ['current' => $m * 100, 'previous' => 0]],
                             'red' => ['clientes_activos' => $m]],
            ]);
        }

        $r = $this->getJson('/warroom/api/kpis/resumen/historial')->assertOk();
        $r->assertJsonCount(6, 'puntos');
        $this->assertSame('2026-03', $r->json('puntos.0.period'));
        $this->assertEquals(800, $r->json('puntos.5.valor'));

        $this->assertEquals(8, $this->getJson('/warroom/api/kpis/red/historial')->json('puntos.5.valor'));
        $this->assertNull($this->getJson('/warroom/api/kpis/ventas/historial')->json('puntos.5.valor'));
    }

    public function test_sin_permiso_es_403_y_vista_invalida_404(): void
    {
        $this->actingAs($this->usuarioConPermiso(false));
        $this->getJson('/warroom/api/kpis/resumen/historial')->assertForbidden();
        $this->actingAs($this->usuarioConPermiso());
        $this->getJson('/warroom/api/kpis/nada/historial')->assertNotFound();
    }

    private function usuarioConPermiso(bool $con = true): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('warroom.view', 'web');
        $id = DB::table('users')->insertGetId([
            'name' => 'Prueba KPI', 'email' => 'kpi-3886-' . uniqid() . '@example.test',
            'login_user' => 'kpi3886' . uniqid(), 'password' => bcrypt('x'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($con) { $u->givePermissionTo('warroom.view'); }
        return $u;
    }
}
