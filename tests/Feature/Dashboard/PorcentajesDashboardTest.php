<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #4052 (seguimiento de #3681). Porcentajes de las tarjetas del Dashboard con la base vacía:
 * sin división entre cero, porcent 0 y total 0. Datos inventados; correr SOLO por nombre de
 * archivo contra megaisp_test. Todo dentro de una transacción que se deshace.
 */
class PorcentajesDashboardTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
    }

    private function vaciar(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['tickets', 'client_main_information', 'routers'] as $tabla) {
            DB::table($tabla)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_base_vacia_da_porcentaje_y_total_en_cero_sin_dividir_entre_cero(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard_view_dashboard', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->vaciar();
        $this->assertSame(0, DB::table('client_main_information')->count());
        $this->assertSame(0, DB::table('tickets')->count());

        $r = $this->actingAs($u)->postJson('/get-home-statistics-for-tarjets-by-status-c');
        $r->assertOk();

        foreach (['Online', 'ClientNew', 'TicketsOpen', 'Devices'] as $clave) {
            $this->assertEquals(0, $r->json("$clave.total"), "total de $clave");
            $this->assertEquals(0, $r->json("$clave.porcent"), "porcent de $clave");
            $this->assertIsNumeric($r->json("$clave.porcent"));
        }
    }
}
