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
 * Item #4324: acceso a las 6 rutas de /vendedores/payments/* (routes.php, «Pagos de los clientes»).
 * Solo prueba: pasa por el middleware real con la config real y usuarios inventados en transacción.
 * Los POST van sin crear nada (el middleware corta o responde un stub).
 * Ejecutar: php artisan test tests/Feature/Vendedores/RutasPagosClientesAccesoTest.php
 */
class RutasPagosClientesAccesoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    /** [método, uri, permiso que la config exige (null = solo admin)] */
    private const RUTAS = [
        ['GET', '/vendedores/payments', 'seller_view_seller'],
        ['GET', '/vendedores/payments/5/getListPayments', 'seller_follow_payment_client'],
        ['GET', '/vendedores/payments/5/getPayments', null],
        ['POST', '/vendedores/payments/5/getRuleDataSeller', 'seller_view_panel'],
        ['POST', '/vendedores/payments/get-periods-from-seller/5', 'seller_view_panel'],
        ['POST', '/vendedores/payments/5/getMontlyCommissionsBySeller', 'seller_view_panel'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $permiso, ?string $rolExtra = null): User
    {
        $rol = Role::create(['name' => 'rol_prueba_4324_' . uniqid(), 'guard_name' => 'web']);
        if ($permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }
        $user = User::create(['name' => 'Prueba 4324', 'login_user' => 'prueba_4324_' . uniqid()])->fresh();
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

    private function verificarRutasRegistradas(): void
    {
        $registradas = [];
        foreach (Route::getRoutes() as $ruta) {
            if (str_starts_with($ruta->uri(), 'vendedores/payments/') || $ruta->uri() === 'vendedores/payments') {
                foreach ($ruta->methods() as $m) {
                    if ($m !== 'HEAD') {
                        $registradas[] = $m;
                    }
                }
            }
        }
        $this->assertSame(
            array_count_values(array_column(self::RUTAS, 0)),
            array_count_values($registradas)
        );
    }

    public function test_sin_permiso_cada_ruta_da_403(): void
    {
        $sin = $this->usuario(null);
        foreach (self::RUTAS as [$metodo, $uri]) {
            $this->assertSame(403, $this->codigo($sin, $metodo, $uri), "$metodo $uri sin permiso");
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

    public function test_un_permiso_ajeno_no_abre_las_rutas_de_pagos(): void
    {
        // seller_view_panel no abre el listado de pagos de clientes ni su seguimiento.
        $panel = $this->usuario('seller_view_panel');
        $this->assertSame(403, $this->codigo($panel, 'GET', '/vendedores/payments/5/getListPayments'));
        $this->assertSame(403, $this->codigo($panel, 'GET', '/vendedores/payments/5/getPayments'));
        // y el de seguimiento de pagos no abre las de comisiones.
        $seg = $this->usuario('seller_follow_payment_client');
        $this->assertSame(403, $this->codigo($seg, 'POST', '/vendedores/payments/5/getRuleDataSeller'));
    }

    public function test_administrador_abre_todas(): void
    {
        $admin = $this->usuario(null, 'super-administrator');
        foreach (self::RUTAS as [$metodo, $uri]) {
            $this->assertSame(200, $this->codigo($admin, $metodo, $uri), "$metodo $uri admin");
        }
        $this->verificarRutasRegistradas();
    }

    public function test_post_sin_permiso_y_payload_vacio_responde_403_no_valida_ni_crea(): void
    {
        $sin = $this->usuario(null);
        foreach (self::RUTAS as [$metodo, $uri]) {
            if ($metodo !== 'POST') {
                continue;
            }
            $this->actingAs($sin)->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
                ->postJson($uri, [])->assertForbidden();
        }
    }

    public function test_pagos_de_un_vendedor_sin_clientes_no_devuelve_datos_de_otro(): void
    {
        $admin = $this->usuario(null, 'super-administrator');
        $idSinClientes = 987654321;
        $r = $this->actingAs($admin)->getJson("/vendedores/payments/{$idSinClientes}/getPayments")->assertOk();
        $this->assertSame([], array_values((array) ($r->json('data') ?? $r->json())));
    }
}
