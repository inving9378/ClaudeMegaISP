<?php

namespace Tests\Feature\Core\Security;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2019 — rutas de Core (Clientes y Dashboard) registradas en config/route_permission.php con permisos
 * que ya existían. El middleware se invoca directo (sin ejecutar controladores: hay cobros y borrado
 * definitivo). Correr SOLO por nombre de archivo (megaisp_test).
 */
class RutasCore2019PermisosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Roles que ya entraban antes (el middleware los deja pasar sin revisar permisos). */
    private const ROLES_QUE_YA_ENTRABAN = ['super-administrator', 'DESARROLLADOR', 'Super Administrador', 'Administrador'];

    private const ROLES_SIN_PERMISO = ['Mostrador', 'TECNICO', 'Vendedor', 'Supervisor de área'];

    private const TECNICOS = ['GET', '/cliente/billing/payment/tecnicos'];

    private const CLIENTES = [
        'client_view_client' => [
            ['GET', '/cliente/payment_today'],
            ['GET', '/cliente/suspend_today'],
        ],
        'client_edit_client' => [
            ['POST', '/cliente/billing/update-reminders-configuration/{id}'],
        ],
        'client_service_voz_edit_client' => [
            ['POST', '/cliente/clientvozservice/change-voz/{id}'],
        ],
        'client_service_custom_edit_client' => [
            ['POST', '/cliente/clientcustomservice/change-custom/{id}'],
        ],
        'client_document_delete_client' => [
            ['POST', '/cliente/document/destroy/{id}'],
        ],
        'client_payroll_payment_add_client' => [
            ['POST', '/cliente/payment_instalation_cost/services'],
            ['POST', '/cliente/payment_activation_cost'],
            self::TECNICOS,
        ],
        'client_payroll_payment_edit_client' => [
            ['POST', '/cliente/billing/payment/update/{id}'],
            self::TECNICOS,
        ],
    ];

    /**
     * Solo administradores: force_delete borra en definitivo sin pedir ELIMINAR (#2122); el convenio de
     * rectificación cancela facturas y deja el saldo en cero.
     */
    private const SOLO_ADMIN_CLIENTES = [
        ['POST', '/cliente/force_delete'],
        ['POST', '/cliente/billing/client-debit-rectification-agreement/{id}'],
    ];

    private const ESTADISTICAS = [
        ['POST', '/statics/sales-and-prospects/{id}'],
        ['POST', '/statics/sales-and-prospects'],
        ['POST', '/statics/sales-by-medium/{id}'],
        ['POST', '/statics/sales-by-medium'],
        ['POST', '/statics/compare-sales/{id}'],
        ['POST', '/statics/compare-sales'],
        ['POST', '/statics/prospects-by-status/{id}'],
        ['POST', '/statics/prospects-by-status'],
        ['POST', '/statics/ranking-sales'],
        ['POST', '/statics/total-prospects'],
        ['POST', '/statics/total-sales'],
        ['POST', '/statics/total-lost-sales'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringContainsString('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $rol = null, array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Core2019', 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => bcrypt(Str::random(20)), 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $usuario = User::find($id);
        if ($rol) {
            $usuario->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        }
        foreach ($permisos as $permiso) {
            Permission::findOrCreate($permiso, 'web');
            $usuario->givePermissionTo($permiso);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $usuario->fresh();
    }

    /** Usuario con el rol de perfil, pero con el rol vacío: se mide la ruta, no el reparto de cada BD. */
    private function perfilSinPermisos(string $rol): User
    {
        Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web'])->permissions()->detach();

        return $this->usuario($rol);
    }

    private function estado(User $usuario, string $verbo, string $ruta): int
    {
        $this->actingAs($usuario);
        $peticion = Request::create(preg_replace('/\{[^}]+\}/', '1', $ruta), $verbo);
        $peticion->headers->set('Accept', 'application/json');

        return app(CheckRoutePermission::class)->handle($peticion, fn () => response('paso'))->getStatusCode();
    }

    private function assertRutaVigilada(string $verbo, string $ruta): void
    {
        foreach (Route::getRoutes() as $r) {
            if ('/' . ltrim($r->uri(), '/') === $ruta && in_array($verbo, $r->methods(), true)) {
                $this->assertContains('check_route_permission', $r->gatherMiddleware(), "$verbo $ruta");

                return;
            }
        }
        $this->fail("No existe la ruta $verbo $ruta");
    }

    private function revisarPerfiles(array $mapa, array $soloAdmin, array $permisosExtra = []): void
    {
        $admins = array_map(fn ($rol) => $this->usuario($rol), self::ROLES_QUE_YA_ENTRABAN);
        $sinPermiso = array_map(fn ($rol) => $this->perfilSinPermisos($rol), self::ROLES_SIN_PERMISO);
        $sinPermiso[] = $this->usuario();

        $permisosDe = [];
        foreach ($mapa as $permiso => $rutas) {
            foreach ($rutas as [$verbo, $ruta]) {
                $permisosDe["$verbo $ruta"][] = $permiso;
            }
        }

        foreach ($mapa as $permiso => $rutas) {
            $conPermiso = $this->usuario(null, [$permiso]);
            foreach ($rutas as [$verbo, $ruta]) {
                $this->assertRutaVigilada($verbo, $ruta);
                foreach ($admins as $i => $admin) {
                    $this->assertSame(200, $this->estado($admin, $verbo, $ruta), self::ROLES_QUE_YA_ENTRABAN[$i] . " $verbo $ruta");
                }
                foreach ($sinPermiso as $usuario) {
                    $this->assertSame(403, $this->estado($usuario, $verbo, $ruta), $usuario->getRoleNames()->implode(',') . " $verbo $ruta");
                }
                $this->assertSame(200, $this->estado($conPermiso, $verbo, $ruta), "$permiso $verbo $ruta");
            }
        }

        // Cada ruta abre solo con sus permisos: ningún otro de la lista la alcanza.
        foreach ($permisosDe as $clave => $suyos) {
            [$verbo, $ruta] = explode(' ', $clave, 2);
            $conLosDemas = $this->usuario(null, array_values(array_diff(array_keys($mapa), $suyos)));
            $this->assertSame(403, $this->estado($conLosDemas, $verbo, $ruta), "con los demás permisos: $clave");
        }

        $conTodos = $this->usuario(null, [...array_keys($mapa), ...$permisosExtra]);
        foreach ($soloAdmin as [$verbo, $ruta]) {
            $this->assertRutaVigilada($verbo, $ruta);
            $this->assertSame(403, $this->estado($conTodos, $verbo, $ruta), "$verbo $ruta");
            foreach ($admins as $admin) {
                $this->assertSame(200, $this->estado($admin, $verbo, $ruta), "$verbo $ruta");
            }
        }
    }

    public function test_clientes_por_perfil(): void
    {
        $this->revisarPerfiles(self::CLIENTES, self::SOLO_ADMIN_CLIENTES, ['client_delete_client']);
    }

    /** Permisos de solo ver no abren escrituras. */
    public function test_ver_clientes_no_abre_escrituras(): void
    {
        $usuario = $this->usuario(null, ['client_view_client', 'client_view_dashboard', 'client_billing_view_tab_client', 'client_payroll_payment_view_client', 'client_document_view_client']);

        foreach (array_merge(...array_values(self::CLIENTES), ...[self::SOLO_ADMIN_CLIENTES]) as [$verbo, $ruta]) {
            if ($verbo === 'POST') {
                $this->assertSame(403, $this->estado($usuario, $verbo, $ruta), "$verbo $ruta");
            }
        }
    }

    /** Recarga el mapa de rutas con el interruptor I3 en el valor pedido (se lee con env() al cargar). */
    private function interruptorI3(bool $encendido): void
    {
        $clave = 'UNIFICACION_VENDEDORES_I3';
        $previo = [$_ENV[$clave] ?? null, $_SERVER[$clave] ?? null];
        $_ENV[$clave] = $_SERVER[$clave] = $encendido ? 'true' : 'false';
        config(['route_permission' => require base_path('config/route_permission.php')]);
        [$env, $server] = $previo;
        if ($env === null) {
            unset($_ENV[$clave]);
        } else {
            $_ENV[$clave] = $env;
        }
        if ($server === null) {
            unset($_SERVER[$clave]);
        } else {
            $_SERVER[$clave] = $server;
        }
    }

    /** Apagado: igual que antes, las estadísticas del Dashboard son solo de administradores. */
    public function test_estadisticas_con_interruptor_apagado(): void
    {
        $this->interruptorI3(false);
        $this->revisarPerfiles(['seller_view_dashboard' => []], self::ESTADISTICAS);

        $conPermiso = $this->usuario(null, ['seller_view_statics']);
        foreach (self::ESTADISTICAS as [$verbo, $ruta]) {
            $this->assertSame(403, $this->estado($conPermiso, $verbo, $ruta), "$verbo $ruta");
        }
    }

    public function test_estadisticas_con_interruptor_encendido(): void
    {
        $this->interruptorI3(true);
        $this->revisarPerfiles(['seller_view_statics' => self::ESTADISTICAS], []);

        $otroPermiso = $this->usuario(null, ['seller_view_dashboard']);
        foreach (self::ESTADISTICAS as [$verbo, $ruta]) {
            $this->assertSame(403, $this->estado($otroPermiso, $verbo, $ruta), "$verbo $ruta");
        }
    }

    public function test_peticion_real_sin_permiso_recibe_403(): void
    {
        $mostrador = $this->perfilSinPermisos('Mostrador');
        $this->actingAs($mostrador)->getJson('/cliente/billing/payment/tecnicos')->assertStatus(403);
        $this->actingAs($this->usuario(null, ['client_payroll_payment_add_client']))->getJson('/cliente/billing/payment/tecnicos')->assertOk();
    }
}
