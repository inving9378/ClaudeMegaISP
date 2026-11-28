<?php

namespace Tests\Feature\Core;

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
 * Item #2018: guardar sucursal, estado, municipio y colonia (y abrir la edición de sucursal) no estaban
 * registradas en config/route_permission.php. Usa la config REAL y usuarios creados aquí.
 * Ejecutar: php artisan test tests/Feature/Core/RutasLocalizacionPermisoTest.php
 */
class RutasLocalizacionPermisoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const RUTAS = [
        ['GET', '/administracion/sucursal/editar/5', 'edit_sucursal'],
        ['POST', '/administracion/sucursal/update/5', 'edit_sucursal'],
        ['POST', '/administracion/estado/update/5', 'state_edit_state'],
        ['POST', '/administracion/municipio/update/5', 'municipality_edit_municipality'],
        ['POST', '/administracion/colonia/update/5', 'colony_edit_colony'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(string $rol, ?string $permiso = null): User
    {
        $rol = Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        if ($permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }
        $user = User::create([
            'name' => 'Prueba 2018',
            'login_user' => 'prueba_2018_' . uniqid(),
        ])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function codigo(User $user, string $metodo, string $uri): int
    {
        $this->actingAs($user);
        $request = Request::create($uri, $metodo);
        $request->headers->set('Accept', 'application/json');

        return (new CheckRoutePermission())->handle($request, fn ($r) => response('OK', 200))->getStatusCode();
    }

    /** Los únicos que entraban antes (pasan por nombre de rol) siguen entrando. */
    public function test_los_roles_administradores_siguen_entrando(): void
    {
        foreach (['super-administrator', 'DESARROLLADOR', 'Super Administrador', 'Administrador'] as $rol) {
            $user = $this->usuario($rol);
            foreach (self::RUTAS as [$metodo, $uri]) {
                $this->assertSame(200, $this->codigo($user, $metodo, $uri), "$rol $metodo $uri");
            }
        }
    }

    public function test_los_perfiles_sin_el_permiso_reciben_403(): void
    {
        // Roles propios de la prueba (sufijo) para no depender de los permisos que traiga la base de pruebas.
        foreach (['mostrador', 'tecnico', 'vendedor', 'supervisor'] as $perfil) {
            $user = $this->usuario($perfil . '_prueba_2018_' . uniqid());
            foreach (self::RUTAS as [$metodo, $uri]) {
                $this->assertSame(403, $this->codigo($user, $metodo, $uri), "$perfil $metodo $uri");
            }
        }
    }

    public function test_cada_ruta_abre_solo_con_su_permiso(): void
    {
        foreach (self::RUTAS as [$metodo, $uri, $permiso]) {
            $con = $this->usuario('con_2018_' . uniqid(), $permiso);
            $this->assertSame(200, $this->codigo($con, $metodo, $uri), "$permiso $uri");

            $soloVer = $this->usuario('ver_2018_' . uniqid(), str_replace(['edit_sucursal', '_edit_'], ['view_sucursal', '_view_'], $permiso));
            $this->assertSame(403, $this->codigo($soloVer, $metodo, $uri), "solo ver $uri");
        }
    }

    /** «Solo lectura» tiene permisos de edición en dev: registrar la ruta no le deja guardar. */
    public function test_solo_lectura_sigue_sin_poder_guardar(): void
    {
        $user = $this->usuario('Solo lectura', 'state_edit_state');

        $this->actingAs($user)
            ->postJson('/administracion/estado/update/999999', [])
            ->assertStatus(403)
            ->assertJson(['solo_lectura' => true]);
    }

    public function test_no_quedan_rutas_de_crm_ni_localizacion_sin_registrar(): void
    {
        $middleware = new class extends CheckRoutePermission {
            public function coincide(string $patron, string $ruta): bool
            {
                return (bool) preg_match($this->convertRouteToRegex($patron), $ruta);
            }
        };
        $patrones = array_merge(
            CheckRoutePermission::PUBLIC_ROUTES,
            array_keys((array) config('public_routes.rutas', [])),
            ...array_values(config('route_permission')),
        );

        $sin = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! preg_match('#Modules\\\\Core\\\\(CRM|Localizacion)\\\\#', $route->getActionName())) {
                continue;
            }
            $ruta = '/' . ltrim($route->uri(), '/');
            if (! collect($patrones)->contains(fn ($p) => $middleware->coincide($p, $ruta))) {
                $sin[] = $ruta;
            }
        }

        $this->assertSame([], $sin);
    }
}
