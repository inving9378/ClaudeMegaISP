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
 * #2017 — rutas de Core (Configuracion, Release, Documentacion, Documentos) registradas en
 * config/route_permission.php con permisos que ya existían. El middleware se invoca directo (sin
 * ejecutar controladores: hay despliegues, envíos y cambios en routers). Correr SOLO por nombre de
 * archivo (megaisp_test).
 */
class RutasCore2017PermisosTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** Roles que ya entraban antes (el middleware los deja pasar sin revisar permisos). */
    private const ROLES_QUE_YA_ENTRABAN = ['super-administrator', 'DESARROLLADOR', 'Super Administrador', 'Administrador'];

    private const ROLES_SIN_PERMISO = ['Mostrador', 'TECNICO', 'Vendedor', 'Supervisor de área'];

    private const CONFIGURACION = [
        'GET /admin/configuracion-nueva' => ['config_view_module'],
        'GET /configuracion/team' => ['config_view_scheduling'],
        'POST /configuracion/team/table' => ['config_view_scheduling'],
        'GET /configuracion/team/editar/{id}' => ['config_view_scheduling'],
        'POST /configuracion/rules/general-config' => ['config_view_sales'],
        'GET /configuracion/rules/get-all' => ['config_view_sales'],
        'POST /configuracion/rules/save-general-config' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/nomenclature/change-client' => ['nomenclature_edit_nomenclature'],
        'POST /configuracion/service_in_address_list/add' => ['service_in_address_list_add_service_in_address_list'],
        'GET /configuracion/service_in_address_list/editar/{id}' => ['service_in_address_list_edit_service_in_address_list'],
        'POST /configuracion/service_in_address_list/update/{id}' => ['service_in_address_list_edit_service_in_address_list'],
        'POST /configuracion/service_in_address_list/destroy/{id}' => ['service_in_address_list_delete_service_in_address_list'],
        'POST /configuracion/service_in_address_list/mikrotik-remove-address-list/{id}' => ['service_in_address_list_delete_service_in_address_list'],
        'GET /configuracion/billing-reminder/editar/{id}' => ['config_view_messages', 'configuracion.cobranza.gestionar'],
        'POST /configuracion/billing-reminder/update/{id}' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/email-setting/editar/{id}' => ['config_view_messages', 'configuracion.cobranza.gestionar'],
        'POST /configuracion/email-setting/update/{id}' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/envios-automaticos' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/envios-automaticos/estado' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/envios-automaticos/depurar/conteo' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/envios-automaticos/cola' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/envios-automaticos/cola/listar' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/encender' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/apagar' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/ritmo' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/proforma/encender' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/proforma/apagar' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/proforma/dias' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/depurar' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/cola/conteo' => ['configuracion.cobranza.gestionar'],
        'POST /configuracion/envios-automaticos/cola/aplicar' => ['configuracion.cobranza.gestionar'],
        'GET /configuracion/api-movil' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/get' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/tokens' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/tokens/data' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/docs' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/docs/endpoints' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/logs' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/logs/data' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api-movil/logs/csv' => ['configuracion.seguridad.gestionar'],
        'POST /configuracion/api-movil/update' => ['configuracion.seguridad.gestionar'],
        'POST /configuracion/api-movil/tokens/{id}/revoke' => ['configuracion.seguridad.gestionar'],
        'POST /configuracion/api-movil/tokens/revoke-all' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api/catalogo/catalog' => ['configuracion.seguridad.gestionar'],
        'GET /configuracion/api/catalogo/keys' => ['configuracion.seguridad.gestionar'],
        'POST /configuracion/api/catalogo/keys' => ['configuracion.seguridad.gestionar'],
        'DELETE /configuracion/api/catalogo/keys/{id}' => ['configuracion.seguridad.gestionar'],
    ];

    /** Sin permiso existente de alta/edición/borrado: siguen solo para administradores. */
    private const CONFIGURACION_SOLO_ADMIN = [
        'POST /configuracion/team/add',
        'POST /configuracion/team/update/{id}',
        'POST /configuracion/team/destroy/{id}',
    ];

    private const RELEASE = [
        'GET /releases/{id}/plan-regreso' => ['release_view_release'],
        'GET /releases/{releaseId}/descriptions' => ['release_view_release'],
        'GET /releases/generate-changelog/{requestId}' => ['release_view_release'],
        'POST /releases/{id}/redeploy' => ['releases.despliegue.gestionar'],
        'POST /releases/deployment/{id}/retry' => ['releases.despliegue.gestionar'],
        'GET /releases/deployment/{id}/status' => ['releases.despliegue.gestionar'],
        'GET /releases/deployment/{id}/log' => ['releases.despliegue.gestionar'],
    ];

    private const DOCUMENTACION = [
        'GET /administracion/documentation/documentation_menu' => ['documentation_view_documentation'],
        'POST /administracion/documentation/documentation_menu/table' => ['documentation_view_documentation'],
        'GET /administracion/documentation/documentation_menu/tree' => ['documentation_view_documentation'],
        'GET /administracion/documentation/documentation_submenu' => ['documentation_view_documentation'],
    ];

    private const DOCUMENTOS = [
        'POST /administracion/document_template/show_content_template/{id}' => ['documentos.view', 'config_view_system'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_configuracion_por_perfil(): void
    {
        $this->revisarPerfiles(self::CONFIGURACION, self::CONFIGURACION_SOLO_ADMIN);
    }

    public function test_release_por_perfil(): void
    {
        $this->revisarPerfiles(self::RELEASE);
    }

    public function test_documentacion_por_perfil(): void
    {
        $this->revisarPerfiles(self::DOCUMENTACION);
    }

    public function test_documentos_por_perfil(): void
    {
        $this->revisarPerfiles(self::DOCUMENTOS);
    }

    public function test_peticion_real_sin_permiso_recibe_403(): void
    {
        $this->actingAs($this->usuario('Mostrador'))->getJson('/configuracion/api-movil/get')->assertStatus(403);
    }

    private function usuario(?string $rol = null, array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => 'Core2017', 'email' => Str::random(10) . '@example.test',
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

    /**
     * @param array<string, string[]> $rutas      "VERBO /ruta" => permisos que la abren
     * @param string[]                $soloAdmin  rutas sin permiso existente: siguen solo para administradores
     */
    private function revisarPerfiles(array $rutas, array $soloAdmin = []): void
    {
        $admins = array_map(fn ($rol) => $this->usuario($rol), self::ROLES_QUE_YA_ENTRABAN);
        $sinPermiso = array_map(fn ($rol) => $this->usuario($rol), self::ROLES_SIN_PERMISO);
        $sinPermiso[] = $this->usuario();

        $permisos = array_values(array_unique(array_merge(...array_values($rutas))));
        $conUno = [];
        foreach ($permisos as $permiso) {
            $conUno[$permiso] = $this->usuario(null, [$permiso]);
        }

        foreach ($rutas as $clave => $abren) {
            [$verbo, $ruta] = explode(' ', $clave);
            $this->assertRutaVigilada($verbo, $ruta);
            foreach ($admins as $i => $admin) {
                $this->assertSame(200, $this->estado($admin, $verbo, $ruta), self::ROLES_QUE_YA_ENTRABAN[$i] . " $clave");
            }
            foreach ($sinPermiso as $usuario) {
                $this->assertSame(403, $this->estado($usuario, $verbo, $ruta), $usuario->getRoleNames()->implode(',') . " $clave");
            }
            foreach ($conUno as $permiso => $usuario) {
                $esperado = in_array($permiso, $abren, true) ? 200 : 403;
                $this->assertSame($esperado, $this->estado($usuario, $verbo, $ruta), "$permiso $clave");
            }
        }

        $conTodos = $this->usuario(null, $permisos);
        foreach ($soloAdmin as $clave) {
            [$verbo, $ruta] = explode(' ', $clave);
            $this->assertRutaVigilada($verbo, $ruta);
            $this->assertSame(403, $this->estado($conTodos, $verbo, $ruta), $clave);
            foreach ($admins as $admin) {
                $this->assertSame(200, $this->estado($admin, $verbo, $ruta), $clave);
            }
        }
    }
}
