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
 * Item #3679. Endpoints POST de tarjetas y bloques de HomeController:
 * 200 con estructura para quien tiene el permiso de la ruta, 403 para quien no.
 * Datos inventados; correr SOLO por nombre de archivo contra megaisp_test.
 */
class HomeControllerEndpointsTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** ruta => [permiso de config/route_permission.php, claves esperadas en el JSON] */
    private const ENDPOINTS = [
        '/get-home-statistics-for-tarjets-by-status-c' => ['dashboard_view_dashboard', ['Online', 'ClientNew', 'TicketsOpen', 'Devices']],
        '/get-home-statistics-for-text-card-in-dashboard-c' => ['dashboard_view_info_invoice_transaction', ['invoises', 'transactions']],
        '/get-stats-client-card-in-dashboard-c' => ['dashboard_view_block_client', ['Total', 'Nuevo']],
        '/get-stats-ticket-card-in-dashboard-c' => ['dashboard_view_block_ticket', ['Nuevo', 'Trabajo en curso', 'Resuelto', 'Esperando al agente']],
        '/get-stats-finance-card-in-dashboard-c' => ['dashboard_view_block_finance', ['Mes Actual', 'Pagos', 'Mes Pasado']],
        '/get-stats-facturacion-card-in-dashboard-c' => ['dashboard_view_block_finance', ['Mes actual']],
        '/get-stats-server-card-in-dashboard-c' => ['dashboard_view_block_server_status', null],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();
    }

    private function usuario(?string $permiso = null): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        if ($permiso) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
        return $u;
    }

    public function test_cada_endpoint_responde_200_con_el_permiso(): void
    {
        foreach (self::ENDPOINTS as $ruta => [$permiso, $claves]) {
            $r = $this->actingAs($this->usuario($permiso))->postJson($ruta);
            $this->assertSame(200, $r->status(), "{$ruta} con {$permiso}");
            foreach ((array) $claves as $k) {
                $r->assertJsonStructure([$k]);
            }
            if ($claves === null) {
                $this->assertIsArray($r->json(), $ruta);
            }
        }
    }

    public function test_cada_endpoint_responde_403_sin_el_permiso(): void
    {
        foreach (array_keys(self::ENDPOINTS) as $ruta) {
            $r = $this->actingAs($this->usuario())->postJson($ruta);
            $this->assertSame(403, $r->status(), $ruta);
        }
    }

    public function test_un_permiso_de_otro_bloque_no_abre_el_endpoint(): void
    {
        $r = $this->actingAs($this->usuario('dashboard_view_block_ticket'))->postJson('/get-stats-client-card-in-dashboard-c');
        $this->assertSame(403, $r->status());
    }
}
