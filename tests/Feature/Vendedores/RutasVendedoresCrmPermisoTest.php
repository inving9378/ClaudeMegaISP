<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #1957: rutas que estaban sin permiso registrado en config/route_permission.php
 * (el middleware las negaba a todo no-admin). Usa la config REAL y usuarios creados aquí.
 * Ejecutar: php artisan test tests/Feature/Vendedores/RutasVendedoresCrmPermisoTest.php
 */
class RutasVendedoresCrmPermisoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuarioConRolQueTiene(?string $permiso): User
    {
        $rol = Role::create(['name' => 'rol_prueba_1957_' . uniqid(), 'guard_name' => 'web']);
        if ($permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }
        $user = User::create([
            'name' => 'Prueba 1957',
            'login_user' => 'prueba_1957_' . uniqid(),
        ])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function codigo(User $user, string $uri, string $metodo = 'GET'): int
    {
        $this->actingAs($user);
        $request = Request::create($uri, $metodo);
        $request->headers->set('Accept', 'application/json');

        return (new CheckRoutePermission())->handle($request, fn ($r) => response('OK', 200))->getStatusCode();
    }

    public function test_crm_tablero_abre_con_crm_view_crm(): void
    {
        $this->assertSame(200, $this->codigo($this->usuarioConRolQueTiene('crm_view_crm'), '/crm'));
    }

    public function test_crm_tablero_da_403_sin_el_permiso(): void
    {
        $this->assertSame(403, $this->codigo($this->usuarioConRolQueTiene(null), '/crm'));
    }

    public function test_vendedor_update_exige_seller_edit_seller(): void
    {
        $this->assertSame(200, $this->codigo($this->usuarioConRolQueTiene('seller_edit_seller'), '/vendedores/5/update', 'POST'));
        $this->assertSame(403, $this->codigo($this->usuarioConRolQueTiene(null), '/vendedores/5/update', 'POST'));
    }

    public function test_vendedor_pdf_exige_seller_view_seller(): void
    {
        $this->assertSame(200, $this->codigo($this->usuarioConRolQueTiene('seller_view_seller'), '/vendedores/5/pdf'));
        $this->assertSame(403, $this->codigo($this->usuarioConRolQueTiene(null), '/vendedores/5/pdf'));
    }
}
