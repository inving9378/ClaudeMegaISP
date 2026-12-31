<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItemStoreZone;
use App\Models\InventoryStore;
use App\Models\StoreZone;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3745: CRUD de zonas de almacén (StoreZoneController) por las rutas reales /inventory/store_zone/*.
 * Datos sintéticos creados por la propia prueba; correr SOLO por nombre de archivo (megaisp_test).
 */
class ZonaAlmacenCrudTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function almacen(User $u): int
    {
        return DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sintético ' . Str::random(5), 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_crear_zona_la_guarda_y_rechaza_nombre_repetido_en_el_mismo_almacen(): void
    {
        $u = $this->admin();
        $a = $this->almacen($u);
        $b = $this->almacen($u);

        $r = $this->actingAs($u)->postJson('/inventory/store_zone/add', ['name' => 'Estante A', 'store_id' => $a]);
        $r->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('store_zones', ['name' => 'Estante A', 'store_id' => $a]);

        // Mismo nombre en el mismo almacén: 422; en otro almacén: permitido.
        $this->actingAs($u)->postJson('/inventory/store_zone/add', ['name' => 'Estante A', 'store_id' => $a])
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($u)->postJson('/inventory/store_zone/add', ['name' => 'Estante A', 'store_id' => $b])->assertOk();
    }

    public function test_crear_zona_exige_nombre_y_almacen(): void
    {
        $u = $this->admin();
        $this->actingAs($u)->postJson('/inventory/store_zone/add', [])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'store_id']);
    }

    public function test_actualizar_zona_cambia_el_nombre(): void
    {
        $u = $this->admin();
        $a = $this->almacen($u);
        $z = StoreZone::create(['name' => 'Vieja', 'store_id' => $a]);

        $this->actingAs($u)->postJson("/inventory/store_zone/update/{$z->id}", ['name' => 'Nueva', 'store_id' => $a])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame('Nueva', $z->fresh()->name);
    }

    public function test_eliminar_zona_la_borra_y_una_inexistente_da_404(): void
    {
        $u = $this->admin();
        $a = $this->almacen($u);
        $z = StoreZone::create(['name' => 'Borrable', 'store_id' => $a]);

        $this->actingAs($u)->postJson("/inventory/store_zone/destroy/{$z->id}")->assertOk();
        $this->assertDatabaseMissing('store_zones', ['id' => $z->id]);
        $this->actingAs($u)->postJson('/inventory/store_zone/destroy/99999999')->assertStatus(404);
    }

    public function test_search_y_zonas_por_almacen_solo_traen_las_de_ese_almacen_en_orden(): void
    {
        $u = $this->admin();
        $a = $this->almacen($u);
        $b = $this->almacen($u);
        StoreZone::create(['name' => 'Zeta', 'store_id' => $a]);
        StoreZone::create(['name' => 'Alfa', 'store_id' => $a]);
        StoreZone::create(['name' => 'Otra', 'store_id' => $b]);

        $r = $this->actingAs($u)->getJson("/inventory/store_zone/search?inventory_store_id=$a");
        $r->assertOk();
        $this->assertSame(['Alfa', 'Zeta'], array_column($r->json('data'), 'name'));
        $this->assertFalse($r->json('pagination.has_more'));

        $p = $this->actingAs($u)->getJson("/inventory/store_zone/search?inventory_store_id=$a&per_page=1");
        $this->assertTrue($p->json('pagination.has_more'));

        $g = $this->actingAs($u)->getJson("/inventory/store_zone/get-store-zones-by-store/$b");
        $g->assertOk();
        $this->assertSame(['Otra'], array_column($g->json(), 'name'));
    }

    public function test_get_by_id_y_pantalla_de_zonas_por_almacen(): void
    {
        $u = $this->admin();
        $a = $this->almacen($u);
        $z = StoreZone::create(['name' => 'Consulta', 'store_id' => $a]);

        $this->actingAs($u)->getJson("/inventory/store_zone/get-by-id/{$z->id}")->assertOk()->assertJson(['name' => 'Consulta']);
        $this->actingAs($u)->getJson('/inventory/store_zone/get-by-id/99999999')->assertStatus(404);
        $this->actingAs($u)->get("/inventory/store_zone/show-zones-by-store/$a")->assertOk();
    }

    public function test_update_zone_mueve_la_cantidad_de_una_zona_a_otra(): void
    {
        $u = $this->admin();
        $a = $this->almacen($u);
        $z1 = StoreZone::create(['name' => 'Origen', 'store_id' => $a]);
        $z2 = StoreZone::create(['name' => 'Destino', 'store_id' => $a]);
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético ' . Str::random(4), 'type' => 'material', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $item = DB::table('inventory_items')->insertGetId(['name' => 'Artículo sintético ' . Str::random(4), 'inventory_item_type_id' => $tipo, 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        InventoryItemStoreZone::create(['inventory_item_id' => $item, 'store_zone_id' => $z1->id, 'inventory_store_id' => $a, 'quantity' => 7]);

        $this->actingAs($u)->postJson('/inventory/store_zone/update-zone', [
            'inventory_store_id' => $a, 'item_id' => $item, 'zone_old' => $z1->id, 'store_zone_id' => $z2->id,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseMissing('inventory_item_store_zones', ['inventory_item_id' => $item, 'store_zone_id' => $z1->id]);
        $this->assertEquals(7, InventoryItemStoreZone::where(['inventory_item_id' => $item, 'store_zone_id' => $z2->id])->value('quantity'));
    }

    public function test_update_zone_con_almacen_inexistente_da_500_controlado(): void
    {
        $u = $this->admin();
        $this->actingAs($u)->postJson('/inventory/store_zone/update-zone', ['inventory_store_id' => 99999999, 'item_id' => 1, 'store_zone_id' => 1])
            ->assertStatus(500)->assertJson(['success' => false]);
    }
}
