<?php

namespace Tests\Feature\Usuarios;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * #2005 — rutas del módulo Usuarios que no tenían permiso registrado. Prueba por perfil: los roles que ya
 * entraban siguen entrando, quien no tiene el permiso recibe 403 y quien lo tiene pasa.
 * Se ejecuta solo el middleware (nunca el controlador: varias de estas rutas facturan o suspenden).
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class PermisosRutasUsuariosTest extends TestCase
{
    use DatabaseTransactions;

    private const GESTIONAR = 'administracion.permisos.gestionar';
    private const PROCESOS = 'configuracion.procesos_masivos.ejecutar';
    private const DIRECCIONES = ['user_view_user', 'user_add_user', 'user_edit_user'];

    /** verbo, uri => permisos que la abren */
    private const RUTAS = [
        'POST administracion/user/{id}/inactive-or-active' => ['user_delete_user'],
        'PATCH administracion/user/{id}/bloquear' => ['user_edit_user'],
        'GET administracion/addresses/states' => self::DIRECCIONES,
        'GET administracion/addresses/{id}/municipalities' => self::DIRECCIONES,
        'GET administracion/addresses/{id}/colonies' => self::DIRECCIONES,
        'GET administracion/permisos/catalog' => [self::GESTIONAR],
        'GET administracion/permisos/get-permission-for-role/{id}' => [self::GESTIONAR],
        'POST administracion/permisos/update-permission-for-role/{id}' => [self::GESTIONAR],
        'POST administracion/permisos/sync-roles' => [self::GESTIONAR],
        'GET administracion/clean-all-client-service' => [self::PROCESOS],
        'GET administracion/add-clients-imported-to-mikrotik' => [self::PROCESOS],
        'GET administracion/set-state-municipality-and-colony' => [self::PROCESOS],
        'GET administracion/suspend_clients' => [self::PROCESOS],
        'GET administracion/billing_services' => [self::PROCESOS],
        'GET administracion/billing_services_to_client_active_promise_payment' => [self::PROCESOS],
        'POST administracion/active-schedule-process' => [self::PROCESOS],
        'GET administracion/check-schedule-process' => [self::PROCESOS],
        'GET administracion/rectify_address_list' => [self::PROCESOS],
    ];

    /** Roles que el middleware deja pasar sin revisar permisos: son los únicos que hoy entraban. */
    private const ENTRABAN = ['super-administrator', 'DESARROLLADOR', 'Super Administrador', 'Administrador'];

    private const SIN_PERMISO = ['Mostrador', 'TECNICO', 'Vendedor', 'SUPERVISOR_MOSTRADOR'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $rol = null, array $permisos = []): User
    {
        static $n = 0;
        $n++;
        $usuario = User::forceCreate([
            'name' => 'Prueba rutas usuarios',
            'login_user' => "prueba_rutas_usuarios_{$n}",
            'email' => "prueba_rutas_usuarios_{$n}@sistema.local",
            'estado' => 'activo',
        ]);
        if ($rol) {
            // Rol vacío dentro de la transacción: los permisos del perfil se dan al usuario, de forma explícita.
            $usuario->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        }
        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
            $usuario->givePermissionTo($permiso);
        }

        return $usuario;
    }

    private function estado(User $usuario, string $ruta): int
    {
        [$verbo, $uri] = explode(' ', $ruta);
        $this->actingAs($usuario);
        $request = Request::create('/' . str_replace('{id}', '999999999', $uri), $verbo);
        $request->headers->set('Accept', 'application/json');

        return app(CheckRoutePermission::class)->handle($request, fn () => response('paso', 200))->getStatusCode();
    }

    /** El perfil conserva solo los permisos propios: se limpian los que traiga el rol sembrado. */
    private function sinPermisosDeRol(string $rol): void
    {
        $id = Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web'])->id;
        DB::table('role_has_permissions')->where('role_id', $id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_las_rutas_existen_y_pasan_por_la_revision_de_permisos(): void
    {
        $registradas = [];
        foreach (Route::getRoutes() as $ruta) {
            foreach (array_diff($ruta->methods(), ['HEAD']) as $verbo) {
                $registradas["{$verbo} {$ruta->uri()}"] = $ruta->middleware(); // sin instanciar controladores
            }
        }
        foreach (array_keys(self::RUTAS) as $ruta) {
            $this->assertArrayHasKey($ruta, $registradas);
            $this->assertContains('check_route_permission', $registradas[$ruta], $ruta);
        }
    }

    public function test_los_roles_que_ya_entraban_siguen_entrando(): void
    {
        foreach (self::ENTRABAN as $rol) {
            $this->sinPermisosDeRol($rol);
            $usuario = $this->usuario($rol);
            foreach (array_keys(self::RUTAS) as $ruta) {
                $this->assertSame(200, $this->estado($usuario, $ruta), "{$rol}: {$ruta}");
            }
        }
    }

    public function test_cada_perfil_sin_el_permiso_recibe_403(): void
    {
        foreach (self::SIN_PERMISO as $rol) {
            $this->sinPermisosDeRol($rol);
            $usuario = $this->usuario($rol);
            foreach (array_keys(self::RUTAS) as $ruta) {
                $this->assertSame(403, $this->estado($usuario, $ruta), "{$rol}: {$ruta}");
            }
        }
    }

    public function test_cada_permiso_abre_solo_sus_rutas(): void
    {
        $permisos = array_unique(array_merge(...array_values(self::RUTAS)));
        foreach ($permisos as $permiso) {
            $usuario = $this->usuario(null, [$permiso]);
            foreach (self::RUTAS as $ruta => $abren) {
                $esperado = in_array($permiso, $abren, true) ? 200 : 403;
                $this->assertSame($esperado, $this->estado($usuario, $ruta), "{$permiso}: {$ruta}");
            }
        }
    }

    /** Ver usuarios (lo que tiene el supervisor de mostrador) solo suma los catálogos de dirección. */
    public function test_supervisor_con_ver_usuarios_no_puede_escribir(): void
    {
        $this->sinPermisosDeRol('SUPERVISOR_MOSTRADOR');
        $usuario = $this->usuario('SUPERVISOR_MOSTRADOR', ['user_view_user']);
        $this->assertSame(200, $this->estado($usuario, 'GET administracion/addresses/states'));
        $this->assertSame(403, $this->estado($usuario, 'PATCH administracion/user/{id}/bloquear'));
        $this->assertSame(403, $this->estado($usuario, 'POST administracion/user/{id}/inactive-or-active'));
        $this->assertSame(403, $this->estado($usuario, 'POST administracion/permisos/update-permission-for-role/{id}'));
    }

    /** Las migraciones no reparten los permisos de gestión y procesos masivos a roles de negocio. */
    public function test_los_permisos_sensibles_solo_los_tienen_roles_que_ya_pasaban(): void
    {
        $roles = DB::table('role_has_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->whereIn('p.name', [self::GESTIONAR, self::PROCESOS])
            ->pluck('r.name')->unique()->all();
        $this->assertSame([], array_values(array_diff($roles, self::ENTRABAN)));
    }
}
