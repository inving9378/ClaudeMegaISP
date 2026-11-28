<?php

namespace Tests\Feature\Clientes;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #1778 — get-receipt-for-client y get-user-for-client ya no son alcanzables por cualquier sesión:
 * piden client_view_client (que tienen todos los roles que usan los formularios de pago y servicio).
 */
class RutasAuxiliaresPermisoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTAS = ['/cliente/get-receipt-for-client', '/cliente/get-user-for-client'];

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'client_view_client', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(bool $conPermiso): User
    {
        $u = User::factory()->create();
        if ($conPermiso) {
            $u->givePermissionTo('client_view_client');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    public function test_sesion_sin_permiso_recibe_403(): void
    {
        $u = $this->usuario(false);
        foreach (self::RUTAS as $ruta) {
            $this->actingAs($u)->postJson($ruta)->assertStatus(403);
        }
    }

    public function test_sesion_con_client_view_client_pasa_el_filtro(): void
    {
        $u = $this->usuario(true);
        foreach (self::RUTAS as $ruta) {
            $r = $this->actingAs($u)->postJson($ruta);
            $this->assertNotEquals(403, $r->getStatusCode(), $ruta);
        }
    }

    public function test_sin_sesion_no_entra(): void
    {
        foreach (self::RUTAS as $ruta) {
            $this->assertContains($this->post($ruta)->getStatusCode(), [301, 302, 401, 403, 419]);
        }
    }
}
