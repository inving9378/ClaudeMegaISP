<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 30-dic-2026 (#3688): HomeController::index elige la vista de inicio según el rol. Staff ve el tablero
 * (`<dashboard>`), el rol client ve el placeholder y sin sesión se manda al login. Datos sintéticos; correr
 * SOLO por nombre de archivo contra megaisp_test.
 */
class VistaInicioPorRolTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
    }

    private function usuario(string $rol): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_staff_recibe_la_vista_del_tablero(): void
    {
        $res = $this->actingAs($this->usuario('super-administrator'))->get('/home');

        $res->assertOk();
        $res->assertViewIs('core-dashboard::started-page');
    }

    public function test_el_rol_client_recibe_el_placeholder(): void
    {
        $res = $this->actingAs($this->usuario('client'))->get('/home');

        $res->assertOk();
        $res->assertViewIs('core-dashboard::started-page-client');
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->get('/home')->assertRedirect();
        $this->assertStringContainsString('login', $this->get('/home')->headers->get('Location'));
    }
}
