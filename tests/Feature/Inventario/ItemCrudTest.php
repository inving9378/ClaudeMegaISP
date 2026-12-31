<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #3747: alta, edición y baja de artículo (InventoryItemController: store, storeCustom, update, destroy).
 * Datos inventados creados por la propia prueba; correr SOLO por nombre de archivo (megaisp_test).
 */
class ItemCrudTest extends TestCase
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

    private function escenario(User $u): array
    {
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético ' . Str::random(4), 'type' => 'material', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $almacen = DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sintético ' . Str::random(4), 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $zona = DB::table('store_zones')->insertGetId(['name' => 'Zona sintética', 'description' => 'x', 'store_id' => $almacen, 'created_at' => now(), 'updated_at' => now()]);

        return [$tipo, $almacen, $zona];
    }

    private function datos(int $tipo, int $almacen, int $zona, array $extra = []): array
    {
        return array_merge([
            'name' => 'Artículo sintético ' . Str::random(5), 'initial_stock' => 7, 'inventory_item_type_id' => $tipo,
            'inventory_store_id' => $almacen, 'store_zone_id' => $zona, 'high_limit' => 10, 'middle_limit' => 5, 'unidad' => 'pieza',
        ], $extra);
    }

    public function test_el_alta_crea_movimiento_inicial_y_stock_por_zona(): void
    {
        $u = $this->admin();
        [$tipo, $almacen, $zona] = $this->escenario($u);
        $d = $this->datos($tipo, $almacen, $zona);

        $r = $this->actingAs($u)->postJson('/inventory/inventory_item/add', $d);
        $r->assertOk()->assertJsonPath('success', true);
        $id = $r->json('model.id');

        $this->assertDatabaseHas('inventory_items', ['id' => $id, 'name' => $d['name']]);
        $mov = DB::table('inventory_movements')->where('inventory_item_id', $id)->first();
        $this->assertNotNull($mov);
        $this->assertEquals(1, $mov->is_initial);
        $this->assertEquals(7, $mov->quantity);
        $this->assertEquals($zona, $mov->store_zone_id);
        $this->assertEquals(7, DB::table('inventory_item_store_zones')->where(['inventory_item_id' => $id, 'store_zone_id' => $zona])->value('quantity'));
    }

    public function test_el_alta_rechaza_datos_invalidos_sin_crear_nada(): void
    {
        $u = $this->admin();
        [$tipo, $almacen, $zona] = $this->escenario($u);
        $antes = DB::table('inventory_items')->count();

        $this->actingAs($u)->postJson('/inventory/inventory_item/add', $this->datos($tipo, $almacen, $zona, ['initial_stock' => 0]))->assertStatus(422);
        $this->actingAs($u)->postJson('/inventory/inventory_item/add', $this->datos($tipo, $almacen, $zona, ['middle_limit' => 50]))->assertStatus(422);
        $this->assertSame($antes, DB::table('inventory_items')->count());
    }

    public function test_alta_custom_con_varios_seriales_separados_por_coma(): void
    {
        $u = $this->admin();
        [$tipo, $almacen, $zona] = $this->escenario($u);
        $modelo = DB::table('inventory_item_custom_models')->insertGetId(array_filter([
            'name' => 'Modelo sintético', 'inventory_item_type_id' => $tipo,
            'created_at' => now(), 'updated_at' => now(),
        ], fn($v, $k) => Schema::hasColumn('inventory_item_custom_models', $k), ARRAY_FILTER_USE_BOTH));
        $s = Str::upper(Str::random(5));
        $d = $this->datos($tipo, $almacen, $zona, ['inventory_item_custom_model_id' => $modelo, 'serial_number' => "{$s}A,{$s}B,{$s}C"]);
        unset($d['initial_stock']);

        $this->actingAs($u)->postJson('/inventory/inventory_item/add-custom', $d)->assertOk()->assertJsonPath('success', true);

        $items = DB::table('inventory_items')->whereIn('serial_number', ["{$s}A", "{$s}B", "{$s}C"])->get();
        $this->assertCount(3, $items);
        foreach ($items as $it) {
            $mov = DB::table('inventory_movements')->where('inventory_item_id', $it->id)->first();
            $this->assertEquals(1, $mov->quantity);
            $this->assertEquals(1, $mov->is_initial);
        }
    }

    public function test_la_edicion_actualiza_el_articulo(): void
    {
        $u = $this->admin();
        [$tipo, $almacen, $zona] = $this->escenario($u);
        $id = $this->actingAs($u)->postJson('/inventory/inventory_item/add', $this->datos($tipo, $almacen, $zona))->json('model.id');

        $r = $this->actingAs($u)->postJson("/inventory/inventory_item/update/$id", $this->datos($tipo, $almacen, $zona, ['name' => 'Renombrado sintético', 'initial_stock' => 7]));
        $r->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('inventory_items', ['id' => $id, 'name' => 'Renombrado sintético']);
    }

    public function test_la_baja_de_un_articulo_sin_movimientos_lo_quita(): void
    {
        $u = $this->admin();
        [$tipo] = $this->escenario($u);
        $id = DB::table('inventory_items')->insertGetId(['name' => 'Sin historial ' . Str::random(4), 'inventory_item_type_id' => $tipo, 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($u)->postJson("/inventory/inventory_item/destroy/$id")->assertOk();

        $this->assertNull(\App\Models\InventoryItem::find($id));
    }

    public function test_la_baja_de_un_articulo_con_historial_se_rechaza_y_conserva_todo(): void
    {
        // Decisión #3747: el artículo no tiene borrado lógico; la llave foránea de movimientos protege el historial.
        $u = $this->admin();
        [$tipo, $almacen, $zona] = $this->escenario($u);
        $id = $this->actingAs($u)->postJson('/inventory/inventory_item/add', $this->datos($tipo, $almacen, $zona))->json('model.id');

        $this->actingAs($u)->postJson("/inventory/inventory_item/destroy/$id")->assertStatus(500);

        $this->assertNotNull(\App\Models\InventoryItem::find($id));
        $this->assertTrue(DB::table('inventory_movements')->where('inventory_item_id', $id)->where('is_initial', 1)->exists());
    }
}
