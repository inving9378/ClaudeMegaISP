<?php

namespace Tests\Feature\Portal;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Item #3881 — «Entrar como este cliente» (ImpersonacionController, item #553).
 * Datos inventados creados por la propia prueba; DatabaseTransactions los deshace.
 */
class ImpersonacionTest extends PortalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Permission::firstOrCreate(['name' => 'portal.impersonar', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function personal(bool $conAcceso): User
    {
        $id = DB::table('users')->insertGetId([
            'name'       => 'Prueba Impersonacion',
            'login_user' => 'prueba_imp_' . Str::random(8),
            'email'      => Str::random(8) . '@impersonacion.test',
            'password'   => bcrypt(Str::random(32)),
            'estado'     => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $u = User::findOrFail($id);
        if ($conAcceso) {
            $u->givePermissionTo('portal.impersonar');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_personal_con_acceso_entra_como_el_cliente(): void
    {
        $cliente = $this->crearClientePortal();
        $admin = $this->personal(true);

        $r = $this->actingAs($admin)->post('/portal-impersonar/' . $cliente->client_id);

        $r->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticatedAs($cliente, 'cliente');
        $imp = session('portal_impersonacion');
        $this->assertSame($admin->id, $imp['admin_id']);
        $this->assertSame($cliente->client_id, $imp['client_id']);
        // La sesión del admin (guard web) sigue intacta.
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertDatabaseHas('activity_log', [
            'log_name'    => 'portal-impersonacion',
            'description' => 'Entró al portal como el cliente',
            'causer_id'   => $admin->id,
        ]);
    }

    public function test_salir_regresa_al_admin_y_limpia_el_guard_cliente(): void
    {
        $cliente = $this->crearClientePortal();
        $admin = $this->personal(true);

        $this->actingAs($admin)->post('/portal-impersonar/' . $cliente->client_id);
        $this->assertAuthenticatedAs($cliente, 'cliente');

        $r = $this->post('/portal/impersonacion/salir');

        $r->assertRedirect('/cliente/editar/' . $cliente->client_id);
        $this->assertGuest('cliente');
        $this->assertNull(session('portal_impersonacion'));
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertDatabaseHas('activity_log', [
            'log_name'    => 'portal-impersonacion',
            'description' => 'Terminó «entrar como cliente»',
            'causer_id'   => $admin->id,
        ]);
    }

    public function test_usuario_sin_acceso_no_puede_entrar(): void
    {
        $cliente = $this->crearClientePortal();
        $sinAcceso = $this->personal(false);

        $r = $this->actingAs($sinAcceso)->post('/portal-impersonar/' . $cliente->client_id);

        $r->assertForbidden();
        $this->assertGuest('cliente');
        $this->assertNull(session('portal_impersonacion'));
    }

    public function test_sin_sesion_no_puede_entrar(): void
    {
        $cliente = $this->crearClientePortal();

        $this->post('/portal-impersonar/' . $cliente->client_id);

        $this->assertGuest('cliente');
        $this->assertNull(session('portal_impersonacion'));
    }
}
