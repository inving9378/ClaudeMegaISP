<?php

namespace Tests\Feature\Vendedores;

use App\Models\User;
use App\Modules\Core\Auth\Middleware\CheckRoutePermission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #4328: acceso a las rutas POST/DELETE de /vendedores/payments-sellers/* (routes.php, «Pagos de los vendedores»).
 * Solo prueba: pasa por el middleware real con la config real y usuarios inventados en transacción.
 * Con permiso se llama al middleware con un stub (no se ejecuta el controlador): no se crean pagos ni montos.
 * Ejecutar: php artisan test tests/Feature/Vendedores/RutasPagosVendedorEscrituraAccesoTest.php
 */
class RutasPagosVendedorEscrituraAccesoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** [método, uri, permiso que la config exige (null = no registrada: solo administrador)] */
    private const RUTAS = [
        ['POST', '/vendedores/payments-sellers/create', 'seller_add_payment'],
        ['POST', '/vendedores/payments-sellers/5/update', 'seller_edit_payment'],
        ['DELETE', '/vendedores/payments-sellers/5/destroy', 'seller_delete_payment'],
        ['POST', '/vendedores/payments-sellers/store', 'seller_add_payment'],
        ['POST', '/vendedores/payments-sellers/details', 'seller_add_payment'],
        ['POST', '/vendedores/payments-sellers/details-from-payment-type', 'seller_add_payment'],
        ['POST', '/vendedores/payments-sellers/details-from-discount-type', 'seller_add_payment'],
        ['POST', '/vendedores/payments-sellers/collect-debt', 'seller_add_payment'],
        ['POST', '/vendedores/payments-sellers/statement-account/5', null],
        ['POST', '/vendedores/payments-sellers/incomes-account/5', 'seller_view_panel'],
        ['POST', '/vendedores/payments-sellers/expenses-account/5', 'seller_view_panel'],
        ['POST', '/vendedores/payments-sellers/debt-account/5', 'seller_view_panel'],
        ['POST', '/vendedores/payments-sellers/discount-account/5', 'seller_view_panel'],
        ['POST', '/vendedores/payments-sellers/payments-by-seller/5', 'seller_view_panel'],
        ['POST', '/vendedores/payments-sellers/payment-signature/5', 'seller_edit_payment'],
        ['POST', '/vendedores/payments-sellers/pending-payments-by-seller/5', 'seller_view_billing'],
        ['POST', '/vendedores/payments-sellers/discounts-by-seller/5', 'seller_view_panel'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $permiso, ?string $rolExtra = null): User
    {
        $rol = Role::create(['name' => 'rol_prueba_4328_' . uniqid(), 'guard_name' => 'web']);
        if ($permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }
        $user = User::create(['name' => 'Prueba 4328', 'login_user' => 'prueba_4328_' . uniqid()])->fresh();
        $user->assignRole($rol);
        if ($rolExtra) {
            $user->assignRole(Role::firstOrCreate(['name' => $rolExtra, 'guard_name' => 'web']));
        }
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

    public function test_sin_permiso_cada_ruta_da_403(): void
    {
        $sin = $this->usuario(null);
        foreach (self::RUTAS as [$metodo, $uri]) {
            $this->assertSame(403, $this->codigo($sin, $metodo, $uri), "$metodo $uri sin permiso");
        }
    }

    public function test_sin_permiso_por_http_con_payload_vacio_responde_403_y_no_crea_nada(): void
    {
        $sin = $this->usuario(null);
        foreach (self::RUTAS as [$metodo, $uri]) {
            $this->actingAs($sin)->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
                ->json($metodo, $uri, [])->assertForbidden();
        }
    }

    public function test_con_su_permiso_cada_ruta_registrada_abre(): void
    {
        foreach (self::RUTAS as [$metodo, $uri, $permiso]) {
            if ($permiso === null) {
                continue;
            }
            $this->assertSame(200, $this->codigo($this->usuario($permiso), $metodo, $uri), "$metodo $uri con $permiso");
        }
    }

    public function test_un_permiso_ajeno_no_abre_escritura_ni_estado_de_cuenta(): void
    {
        // Ver el panel no permite registrar, editar ni borrar pagos.
        $panel = $this->usuario('seller_view_panel');
        foreach (['/create', '/store', '/collect-debt'] as $fin) {
            $this->assertSame(403, $this->codigo($panel, 'POST', '/vendedores/payments-sellers' . $fin));
        }
        $this->assertSame(403, $this->codigo($panel, 'DELETE', '/vendedores/payments-sellers/5/destroy'));
        $this->assertSame(403, $this->codigo($panel, 'POST', '/vendedores/payments-sellers/5/update'));
        // Registrar pagos no abre el estado de cuenta ni sus movimientos.
        $alta = $this->usuario('seller_add_payment');
        $this->assertSame(403, $this->codigo($alta, 'POST', '/vendedores/payments-sellers/statement-account/5'));
        $this->assertSame(403, $this->codigo($alta, 'POST', '/vendedores/payments-sellers/incomes-account/5'));
        // Borrar pagos no abre registrar.
        $baja = $this->usuario('seller_delete_payment');
        $this->assertSame(403, $this->codigo($baja, 'POST', '/vendedores/payments-sellers/create'));
    }

    public function test_administrador_abre_todas_y_las_rutas_estan_registradas(): void
    {
        $admin = $this->usuario(null, 'super-administrator');
        foreach (self::RUTAS as [$metodo, $uri]) {
            $this->assertSame(200, $this->codigo($admin, $metodo, $uri), "$metodo $uri admin");
        }

        $registradas = [];
        foreach (Route::getRoutes() as $ruta) {
            if (str_starts_with($ruta->uri(), 'vendedores/payments-sellers/')) {
                foreach ($ruta->methods() as $m) {
                    if (in_array($m, ['POST', 'DELETE'], true)) {
                        $registradas[] = $m . ' ' . $ruta->uri();
                    }
                }
            }
        }
        $this->assertCount(count(self::RUTAS), $registradas);
    }
}
