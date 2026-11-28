<?php

namespace Tests\Feature\Clientes;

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
 * Item #2004: rutas de Clientes que estaban sin permiso registrado en config/route_permission.php
 * (el middleware las negaba a todo no-admin). Usa la config REAL y usuarios/roles creados aquí.
 * Ejecutar: php artisan test tests/Feature/Clientes/RutasClientesPermisoTest.php
 */
class RutasClientesPermisoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** [método, uri, permisos que la abren (basta uno)] */
    private const RUTAS = [
        ['GET', '/cliente/payment_today', ['client_view_dashboard']],
        ['GET', '/cliente/suspend_today', ['client_view_dashboard']],
        ['GET', '/cliente/billing/payment/tecnicos', ['client_payroll_payment_add_client', 'client_payroll_payment_edit_client']],
        ['POST', '/cliente/payment_instalation_cost/services', ['client_payroll_payment_add_client']],
        ['POST', '/cliente/payment_activation_cost', ['client_payroll_payment_add_client']],
        ['POST', '/cliente/billing/payment/update/5', ['client_payroll_payment_edit_client']],
        ['POST', '/cliente/document/destroy/5', ['client_document_delete_client']],
        ['POST', '/cliente/clientvozservice/change-voz/5', ['client_service_voz_edit_client']],
        ['POST', '/cliente/clientcustomservice/change-custom/5', ['client_service_custom_edit_client']],
        ['POST', '/cliente/billing/update-reminders-configuration/5', ['client_edit_client']],
    ];

    /** Se dejan sin registrar: ningún permiso existente les corresponde; siguen solo para administradores. */
    private const SOLO_ADMIN = [
        ['POST', '/cliente/force_delete'],
        ['POST', '/cliente/billing/client-debit-rectification-agreement/5'],
    ];

    /** Permisos que cada perfil tiene en DEV (medidos el 2026-11-26) de entre los usados aquí. */
    private const PERFILES = [
        'mostrador' => [
            'client_view_dashboard', 'client_view_client', 'client_edit_client', 'client_billing_view_tab_client',
            'client_payroll_payment_add_client', 'client_payroll_payment_edit_client',
            'client_service_voz_edit_client', 'client_service_custom_edit_client',
        ],
        'supervisor' => [
            'client_view_dashboard', 'client_view_client', 'client_delete_client', 'client_edit_client',
            'client_payroll_payment_add_client', 'client_billing_view_tab_client',
        ],
        'vendedor' => ['client_view_dashboard', 'client_view_client', 'client_edit_client', 'client_billing_view_tab_client'],
        'tecnico' => ['client_view_dashboard'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(Role $rol): User
    {
        $user = User::create([
            'name' => 'Prueba 2004',
            'login_user' => 'prueba_2004_' . uniqid(),
        ])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function usuarioConPermisos(array $permisos): User
    {
        $rol = Role::create(['name' => 'rol_prueba_2004_' . uniqid(), 'guard_name' => 'web']);
        foreach ($permisos as $permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }

        return $this->usuario($rol);
    }

    private function codigo(User $user, string $uri, string $metodo): int
    {
        $this->actingAs($user);
        $request = Request::create($uri, $metodo);
        $request->headers->set('Accept', 'application/json');

        return (new CheckRoutePermission())->handle($request, fn ($r) => response('OK', 200))->getStatusCode();
    }

    public function test_los_roles_de_administracion_siguen_entrando_a_todas(): void
    {
        foreach (['super-administrator', 'Super Administrador', 'Administrador', 'DESARROLLADOR'] as $nombre) {
            $user = $this->usuario(Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']));
            foreach (array_merge(self::RUTAS, self::SOLO_ADMIN) as [$metodo, $uri]) {
                $this->assertSame(200, $this->codigo($user, $uri, $metodo), "$nombre $metodo $uri");
            }
        }
    }

    public function test_cada_ruta_abre_con_su_permiso(): void
    {
        foreach (self::RUTAS as [$metodo, $uri, $permisos]) {
            foreach ($permisos as $permiso) {
                $user = $this->usuarioConPermisos([$permiso]);
                $this->assertSame(200, $this->codigo($user, $uri, $metodo), "$permiso $metodo $uri");
            }
        }
    }

    public function test_sin_el_permiso_de_la_ruta_da_403(): void
    {
        $todos = array_unique(array_merge(...array_column(self::RUTAS, 2)));
        $sinNada = $this->usuarioConPermisos([]);

        foreach (self::RUTAS as [$metodo, $uri, $permisos]) {
            $this->assertSame(403, $this->codigo($sinNada, $uri, $metodo), "sin permisos $metodo $uri");

            // Tiene todos los demás permisos de la tabla, menos los que abren esta ruta.
            $otros = $this->usuarioConPermisos(array_values(array_diff($todos, $permisos)));
            $this->assertSame(403, $this->codigo($otros, $uri, $metodo), "otros permisos $metodo $uri");
        }
    }

    public function test_perfiles_operativos(): void
    {
        foreach (self::PERFILES as $perfil => $tiene) {
            $user = $this->usuarioConPermisos($tiene);
            foreach (self::RUTAS as [$metodo, $uri, $permisos]) {
                $esperado = array_intersect($permisos, $tiene) ? 200 : 403;
                $this->assertSame($esperado, $this->codigo($user, $uri, $metodo), "$perfil $metodo $uri");
            }
        }
    }

    public function test_borrado_fisico_y_acuerdo_de_deuda_siguen_solo_para_administradores(): void
    {
        $user = $this->usuarioConPermisos(array_values(array_unique(array_merge(...array_values(self::PERFILES)))));

        foreach (self::SOLO_ADMIN as [$metodo, $uri]) {
            $this->assertSame(403, $this->codigo($user, $uri, $metodo), "$metodo $uri");
        }
    }
}
