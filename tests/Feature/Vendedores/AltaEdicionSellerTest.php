<?php

namespace Tests\Feature\Vendedores;

use App\Models\Seller;
use App\Models\SellerStatus;
use App\Models\SellerType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Item #4405: alta de vendedor (store) en POST /sellers/seller/add.
 * Fija el comportamiento actual: con `seller_add_seller` pasa el middleware y crea el registro;
 * sin el permiso responde 403 y no crea nada. Usuarios inventados, en transacción.
 * Ejecutar: php artisan test tests/Feature/Vendedores/AltaEdicionSellerTest.php
 */
class AltaEdicionSellerTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const URI = '/sellers/seller/add';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function usuario(?string $permiso): User
    {
        $rol = Role::create(['name' => 'rol_prueba_4405_' . uniqid(), 'guard_name' => 'web']);
        if ($permiso) {
            $rol->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        }
        $user = User::create([
            'name' => 'Prueba 4405',
            'login_user' => 'prueba_4405_' . uniqid(),
        ])->fresh();
        $user->assignRole($rol);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function datosAlta(): array
    {
        $vendedor = User::create([
            'name' => 'Vendedor Inventado 4405',
            'login_user' => 'vend_4405_' . uniqid(),
        ])->fresh();

        $estado = SellerStatus::create(['name' => 'Estado inventado 4405']);
        $tipo = SellerType::create(['name' => 'Tipo inventado 4405']);

        return ['user_id' => $vendedor->id, 'status_id' => $estado->id, 'type_id' => $tipo->id, 'balance' => 0];
    }

    public function test_store_con_permiso_crea_el_vendedor(): void
    {
        $datos = $this->datosAlta();
        $antes = Seller::where('user_id', $datos['user_id'])->count();

        $resp = $this->actingAs($this->usuario('seller_add_seller'))
            ->postJson(self::URI, $datos);

        $resp->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSame($antes + 1, Seller::where('user_id', $datos['user_id'])->count());
    }

    public function test_store_sin_permiso_da_403_y_no_crea(): void
    {
        $datos = $this->datosAlta();

        $resp = $this->actingAs($this->usuario(null))->postJson(self::URI, $datos);

        $resp->assertStatus(403);
        $this->assertSame(0, Seller::where('user_id', $datos['user_id'])->count());
    }
}
