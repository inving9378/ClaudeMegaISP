<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3746 — Proveedores, vendedores y precios por artículo: alta, edición, baja y getPriceForItem por las rutas reales.
 * Datos inventados; correr SOLO por nombre de archivo (megaisp_test).
 */
class ProveedorCrudTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'prov_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function datosProveedor(array $o = []): array
    {
        return array_merge(['name' => 'Proveedor inventado ' . Str::random(5), 'rfc' => 'XAXX010101000',
            'phone' => '5550001111', 'email' => null, 'address' => 'Calle ficticia 1', 'status' => 'active'], $o);
    }

    private function proveedor(): int
    {
        return DB::table('suppliers')->insertGetId(['name' => 'Prov ' . Str::random(5), 'status' => 'active', 'created_by' => auth()->id(),
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function articulo(): int
    {
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo inventado ' . Str::random(5), 'type' => 'material',
            'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('inventory_items')->insertGetId(['inventory_item_type_id' => $tipo, 'name' => 'Artículo inventado ' . Str::random(5), 'created_by' => auth()->id(),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_proveedor_alta_edicion_y_baja(): void
    {
        $this->actingAs($this->admin());
        $d = $this->datosProveedor();

        $r = $this->postJson('/inventory/supplier/add', $d)->assertOk()->assertJson(['success' => true]);
        $id = $r->json('model.id');
        $this->assertDatabaseHas('suppliers', ['id' => $id, 'name' => $d['name']]);

        $this->postJson("/inventory/supplier/update/$id", array_merge($d, ['name' => 'Proveedor renombrado', 'status' => 'inactive']))
            ->assertOk();
        $this->assertDatabaseHas('suppliers', ['id' => $id, 'name' => 'Proveedor renombrado', 'status' => 'inactive']);

        $this->postJson("/inventory/supplier/destroy/$id")->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseMissing('suppliers', ['id' => $id]);
    }

    public function test_proveedor_exige_telefono_o_correo_y_rfc(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/inventory/supplier/add', $this->datosProveedor(['phone' => null, 'email' => null]))->assertStatus(422);
        $this->postJson('/inventory/supplier/add', $this->datosProveedor(['rfc' => '']))->assertStatus(422);
        $this->postJson('/inventory/supplier/add', $this->datosProveedor(['status' => 'otro']))->assertStatus(422);
    }

    public function test_vendedor_alta_edicion_y_baja_ligado_al_proveedor(): void
    {
        $this->actingAs($this->admin());
        $p = $this->proveedor();

        $r = $this->postJson("/inventory/supplier/$p/vendors/add", ['name' => 'Vendedor Uno', 'last_name' => 'Ficticio',
            'phone' => '5550002222', 'status' => 'active'])->assertOk();
        $v = $r->json('model.id');
        $this->assertDatabaseHas('supplier_vendors', ['id' => $v, 'supplier_id' => $p, 'name' => 'Vendedor Uno']);

        $this->getJson("/inventory/supplier/$p/vendors/get-all")->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/inventory/supplier/$p/vendors/update/$v", ['name' => 'Vendedor Dos', 'status' => 'inactive'])->assertOk();
        $this->assertDatabaseHas('supplier_vendors', ['id' => $v, 'name' => 'Vendedor Dos', 'status' => 'inactive']);
        // Inactivo ya no aparece en la lista de activos.
        $this->getJson("/inventory/supplier/$p/vendors/get-all")->assertOk()->assertJsonCount(0, 'data');

        // Otro proveedor no puede borrar a este vendedor.
        $otro = $this->proveedor();
        $this->postJson("/inventory/supplier/$otro/vendors/destroy/$v")->assertStatus(500);
        $this->assertDatabaseHas('supplier_vendors', ['id' => $v]);

        $this->postJson("/inventory/supplier/$p/vendors/destroy/$v")->assertOk();
        $this->assertDatabaseMissing('supplier_vendors', ['id' => $v]);
    }

    public function test_vendedor_exige_nombre_y_estatus_valido(): void
    {
        $this->actingAs($this->admin());
        $p = $this->proveedor();
        $this->postJson("/inventory/supplier/$p/vendors/add", ['name' => '', 'status' => 'active'])->assertStatus(422);
        $this->postJson("/inventory/supplier/$p/vendors/add", ['name' => 'X', 'status' => 'zzz'])->assertStatus(422);
    }

    public function test_precio_por_articulo_alta_edicion_baja_y_get_price_for_item(): void
    {
        $this->actingAs($this->admin());
        $p = $this->proveedor();
        $i = $this->articulo();

        $r = $this->postJson("/inventory/supplier/$p/product-prices/add", ['inventory_item_id' => $i,
            'base_price' => 12.5, 'bulk_price' => 10, 'bulk_min_quantity' => 5, 'is_active' => true])->assertOk();
        $id = $r->json('model.id');
        $this->assertDatabaseHas('supplier_product_prices', ['id' => $id, 'supplier_id' => $p, 'inventory_item_id' => $i]);

        // Duplicado del mismo artículo en el catálogo del proveedor.
        $this->postJson("/inventory/supplier/$p/product-prices/add", ['inventory_item_id' => $i, 'base_price' => 9, 'is_active' => true])
            ->assertStatus(422);

        $g = $this->getJson("/inventory/supplier/product-prices/get-price-for-item?supplier_id=$p&inventory_item_id=$i")->assertOk();
        $this->assertEquals(12.5, $g->json('data.base_price'));

        $this->postJson("/inventory/supplier/$p/product-prices/update/$id", ['base_price' => 15, 'is_active' => true])->assertOk();
        $this->assertEquals(15, (float) DB::table('supplier_product_prices')->where('id', $id)->value('base_price'));

        // Precio inactivo: ya no hay precio para el artículo.
        $this->postJson("/inventory/supplier/$p/product-prices/update/$id", ['base_price' => 15, 'is_active' => false])->assertOk();
        $this->getJson("/inventory/supplier/product-prices/get-price-for-item?supplier_id=$p&inventory_item_id=$i")
            ->assertStatus(404)->assertJson(['success' => false]);

        $this->postJson("/inventory/supplier/$p/product-prices/destroy/$id")->assertOk();
        $this->assertDatabaseMissing('supplier_product_prices', ['id' => $id]);
        $this->postJson("/inventory/supplier/$p/product-prices/destroy/$id")->assertStatus(404);
    }

    public function test_precio_rechaza_negativos_y_get_price_valida_ids(): void
    {
        $this->actingAs($this->admin());
        $p = $this->proveedor();
        $i = $this->articulo();
        $this->postJson("/inventory/supplier/$p/product-prices/add", ['inventory_item_id' => $i, 'base_price' => -1, 'is_active' => true])
            ->assertStatus(422);
        $this->getJson('/inventory/supplier/product-prices/get-price-for-item?supplier_id=0&inventory_item_id=0')->assertStatus(500);
    }
}
