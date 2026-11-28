<?php

namespace Tests\Feature\GestionRed;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #2009: todas las rutas de GestionRed protegidas por check_route_permission tienen patrón en
 * config/route_permission.php (las registraron #1776 y #1777) y abren o niegan según el permiso.
 * Usa la config y las rutas REALES.
 * Ejecutar: php artisan test tests/Feature/GestionRed/RutasGestionRedPermisoTest.php
 */
class RutasGestionRedPermisoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Roles que el middleware deja pasar sin revisar permisos. */
    private const EXENTOS = ['super-administrator', 'Super Administrador', 'Administrador', 'DESARROLLADOR'];

    private const OLT_OPERACION = [
        'olt_view', 'onu_add', 'onu_edit', 'onu_remove', 'onu_enable_disable', 'onu_resync', 'onu_reboot',
        'zone_add', 'odb_add',
    ];

    /** Permisos de GestionRed que cada rol tiene en DEV (medidos el 2026-11-26). */
    private const PERFILES = [
        'admin' => [
            'ipv4_view_ipv4', 'ipv4_add_ipv4', 'ipv4_edit_ipv4', 'ipv4_delete_ipv4',
            'router_view_router', 'router_add_router', 'router_edit_router', 'router_delete_router',
            'onu_type_add', 'vlan_add', ...self::OLT_OPERACION,
        ],
        'supervisor' => ['ipv4_view_ipv4', 'onu_type_add', 'vlan_add', ...self::OLT_OPERACION],
        'mostrador' => self::OLT_OPERACION,
        'tecnico' => [],
        'vendedor' => [],
    ];

    /** [método, uri, perfiles que entran]; los demás reciben 403. */
    private const MUESTRA = [
        ['GET', '/red/ipv4/listar', ['admin', 'supervisor']],
        ['POST', '/red/ipv4/add', ['admin']],
        ['POST', '/red/ipv4/destroy/5', ['admin']],
        ['GET', '/red/router/listar', ['admin']],
        ['POST', '/red/router/update/5', ['admin']],
        ['POST', '/red/router/destroy/5', ['admin']],
        ['POST', '/status-by-router/5', ['admin']],
        ['GET', '/red/mikrotik-sync', []],
        ['POST', '/red/mikrotik-sync/api/servicios/internet/5/reintentar', []],
        ['GET', '/red/discrepancias-sn', []],
        ['GET', '/olts', ['admin', 'supervisor', 'mostrador']],
        ['POST', '/olts/list', ['admin', 'supervisor', 'mostrador']],
        ['POST', '/olts/onus/create', ['admin', 'supervisor', 'mostrador']],
        ['POST', '/olts/onus/reboot/5', ['admin', 'supervisor', 'mostrador']],
        ['DELETE', '/olts/onus/remove/5', ['admin', 'supervisor', 'mostrador']],
        ['POST', '/olts/settings/odbs/store', ['admin', 'supervisor', 'mostrador']],
        ['POST', '/olts/settings/type-onus/store', ['admin', 'supervisor']],
        ['POST', '/olts/settings/olts/5/vlans/store', ['admin', 'supervisor']],
        ['GET', '/olts/mapa-red', []],
        ['POST', '/olts/provision/preview', []],
        ['POST', '/olts/settings/smartolt-config', []],
        ['POST', '/olts/settings/smartolt-config/import', []],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Rutas /red y /olts, más las globales de GestionRed, tal como las registra el router. */
    private function rutas(): array
    {
        $rutas = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->getActionName(), 'App\\Modules\\Addons\\GestionRed\\')
                || preg_match('#^(red|olts)(/|$)#', $r->uri()))
            // /red/ipv6-config es del módulo Ipv6 y la protege el middleware role:.
            ->reject(fn (Route $r) => str_starts_with($r->uri(), 'red/ipv6-config'));

        $this->assertGreaterThan(100, $rutas->count(), 'No se cargaron las rutas de GestionRed');

        return $rutas->map(fn (Route $r) => [
            $r->methods()[0],
            '/' . preg_replace('/\{[^}]+\}/', '5', $r->uri()),
            $r->gatherMiddleware(),
        ])->values()->all();
    }

    /** Permisos de config/route_permission.php cuyo patrón iguala la uri. */
    private function permisosDe(string $uri): array
    {
        return array_keys(array_filter((array) config('route_permission'), function (array $patrones) use ($uri) {
            foreach ($patrones as $patron) {
                $regex = preg_replace('/\{[^}]+\}/', '[^/]+', str_replace('**', '.+', $patron));
                if (preg_match('#^' . $regex . '$#', $uri)) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function usuario(Role $rol): User
    {
        $user = User::create([
            'name' => 'Prueba 2009',
            'login_user' => 'prueba_2009_' . uniqid(),
        ])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function usuarioConPermisos(array $permisos): User
    {
        $rol = Role::create(['name' => 'rol_prueba_2009_' . uniqid(), 'guard_name' => 'web']);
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

    public function test_todas_las_rutas_exigen_sesion_permiso_y_tienen_patron(): void
    {
        foreach ($this->rutas() as [$metodo, $uri, $middleware]) {
            $this->assertContains('auth', $middleware, "$metodo $uri");
            $this->assertContains('check_route_permission', $middleware, "$metodo $uri");
            $this->assertNotEmpty($this->permisosDe($uri), "sin patrón en route_permission: $metodo $uri");
        }
    }

    public function test_cada_ruta_abre_con_su_permiso_y_sin_el_da_403(): void
    {
        $sinNada = $this->usuarioConPermisos([]);
        $conPermiso = [];

        foreach ($this->rutas() as [$metodo, $uri]) {
            $this->assertSame(403, $this->codigo($sinNada, $uri, $metodo), "sin permisos $metodo $uri");
            foreach ($this->permisosDe($uri) as $permiso) {
                $conPermiso[$permiso] ??= $this->usuarioConPermisos([$permiso]);
                $this->assertSame(200, $this->codigo($conPermiso[$permiso], $uri, $metodo), "$permiso $metodo $uri");
            }
        }
    }

    public function test_los_roles_exentos_siguen_entrando_a_todas(): void
    {
        foreach (self::EXENTOS as $nombre) {
            $user = $this->usuario(Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']));
            foreach ($this->rutas() as [$metodo, $uri]) {
                $this->assertSame(200, $this->codigo($user, $uri, $metodo), "$nombre $metodo $uri");
            }
        }
    }

    public function test_perfiles_operativos(): void
    {
        foreach (self::PERFILES as $perfil => $permisos) {
            $user = $this->usuarioConPermisos($permisos);
            foreach (self::MUESTRA as [$metodo, $uri, $entran]) {
                $esperado = in_array($perfil, $entran, true) ? 200 : 403;
                $this->assertSame($esperado, $this->codigo($user, $uri, $metodo), "$perfil $metodo $uri");
            }
        }
    }
}
