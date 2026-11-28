<?php

namespace Tests\Feature\Vendedores;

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
 * #2008 — rutas de vendedores (parte comercial del CRM) que no tenían permiso registrado. Prueba por perfil: los roles
 * que ya entraban siguen entrando, quien no tiene el permiso recibe 403 y quien lo tiene pasa.
 * Se ejecuta solo el middleware (nunca el controlador: varias de estas rutas registran o borran pagos).
 * Correr SOLO por nombre de archivo (megaisp_test).
 */
class PermisosRutasVendedoresTest extends TestCase
{
    use DatabaseTransactions;

    /** verbo, uri => permisos que la abren */
    private const RUTAS = [
        'GET vendedores/payments' => ['seller_view_seller'],
        'POST sellers/seller/get-prospects/{id}' => ['seller_view_seller'],
        'POST sellers/seller/add' => ['seller_add_seller'],
        'GET sellers/seller/editar/{id}' => ['seller_edit_seller'],
        'POST sellers/seller/update/{id}' => ['seller_edit_seller'],
        'POST sellers/seller/destroy/{id}' => ['seller_delete_seller'],
        'GET vendedores/ventas/salesByMedium/{startDate}/{endDate}' => ['seller_view_dashboard'],
        'GET vendedores/ventas/salesByMonth' => ['seller_view_dashboard'],
        'GET vendedores/ventas/salesAndProspectsByDateRange/{startDate}/{endDate}' => ['seller_view_dashboard'],
        'GET vendedores/ventas/rankingSales/{startDate}/{endDate}' => ['seller_view_dashboard'],
        'GET vendedores/ventas/total-prospects' => ['seller_view_dashboard'],
        'GET vendedores/ventas/total-sales' => ['seller_view_dashboard'],
        'GET vendedores/ventas/total-lost-sales' => ['seller_view_dashboard'],
        'POST vendedores/payments-sellers/create' => ['seller_add_payment'],
        'POST vendedores/payments-sellers/store' => ['seller_add_payment'],
        'POST vendedores/payments-sellers/details' => ['seller_add_payment'],
        'POST vendedores/payments-sellers/details-from-payment-type' => ['seller_add_payment'],
        'POST vendedores/payments-sellers/details-from-discount-type' => ['seller_add_payment'],
        'POST vendedores/payments-sellers/collect-debt' => ['seller_add_payment'],
        'GET vendedores/payments-sellers/{id}/edit' => ['seller_edit_payment'],
        'GET vendedores/payments-sellers/{id}/edit-payment' => ['seller_edit_payment'],
        'POST vendedores/payments-sellers/{id}/update' => ['seller_edit_payment'],
        'POST vendedores/payments-sellers/payment-signature/{id}' => ['seller_edit_payment'],
        'DELETE vendedores/payments-sellers/{id}/destroy' => ['seller_delete_payment'],
        'GET vendedores/payments-sellers/{id_seller}/{id_payment}/get-ticket-of-seller' => ['seller_download_payment'],
        'GET vendedores/payments-sellers/{id_seller}/{id_payment}/download-receipt-pdf' => ['seller_download_payment'],
        'GET vendedores/payments-sellers/payment-receipt/{id}' => ['seller_download_payment'],
        'GET vendedores/payments-sellers/payment-receipt-by-type/{id}' => ['seller_download_payment'],
        'GET vendedores/payments-sellers/discount-receipt/{id}' => ['seller_download_payment'],
    ];

    /** Sin registrar a propósito (decisión pendiente en el canal de respuesta): solo roles de administración. */
    private const PENDIENTES = [
        'GET vendedores/prospectos',
        'GET vendedores/prospectos/{id}/getById',
        'GET vendedores/prospectos/statusProspects/{startDate}/{endDate}',
        'GET vendedores/ventas',
        'GET vendedores/payments/{id}/getPayments',
        'POST vendedores/payments-sellers/statement-account/{id}',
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
            'name' => 'Prueba rutas vendedores',
            'login_user' => "prueba_rutas_vendedores_{$n}",
            'email' => "prueba_rutas_vendedores_{$n}@sistema.local",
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
        $request = Request::create('/' . preg_replace('/\{[^}]+\}/', '999999999', $uri), $verbo);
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

    /** Las pendientes no se abren ni juntando todos los permisos usados aquí; los roles de administración sí entran. */
    public function test_las_rutas_pendientes_siguen_solo_para_administracion(): void
    {
        if (config('unificacion.interruptores.vendedores_i3')) {
            $this->markTestSkipped('Con el interruptor I3 encendido las rutas de prospectos tienen permiso propio.');
        }
        $permisos = array_unique(array_merge(['seller_view_prospects', 'seller_view_panel'], ...array_values(self::RUTAS)));
        $con = $this->usuario(null, $permisos);
        $this->sinPermisosDeRol('DESARROLLADOR');
        $admin = $this->usuario('DESARROLLADOR');
        foreach (self::PENDIENTES as $ruta) {
            $this->assertSame(403, $this->estado($con, $ruta), $ruta);
            $this->assertSame(200, $this->estado($admin, $ruta), $ruta);
        }
    }

    /** El vendedor, con lo que hoy le da su rol sobre pagos propios, no puede escribir ni borrar pagos. */
    public function test_vendedor_con_permisos_de_consulta_no_puede_escribir(): void
    {
        $this->sinPermisosDeRol('Vendedor');
        $vendedor = $this->usuario('Vendedor', [
            'seller_view_panel', 'seller_view_prospects', 'seller_view_billing', 'seller_view_sales',
            'seller_follow_payment_client', 'seller_view_all_payments_for_seller',
        ]);
        foreach (array_keys(self::RUTAS) as $ruta) {
            $this->assertSame(403, $this->estado($vendedor, $ruta), $ruta);
        }
    }
}
