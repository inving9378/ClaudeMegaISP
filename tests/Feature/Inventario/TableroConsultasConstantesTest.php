<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\StoreZone;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #2899 (patrón de #2528): el Tablero de Inventario (/inventory/tablero/datos) debe hacer el mismo número de
 * consultas con 1 almacén que con 30. Datos de prueba propios.
 */
class TableroConsultasConstantesTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        $u = new User();
        $l = 'tab_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach (['inventory_view_inventory', 'inventory_store_view_inventory_store'] as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    /** Un almacén con zona, artículo con existencia, nivel mínimo y un movimiento de entrada. */
    private function sembrar(int $k, string $sufijo, User $resp): void
    {
        $a = InventoryStore::create(['name' => "Alm $k $sufijo", 'description' => 'x', 'user_id' => $resp->id]);
        StoreZone::create(['name' => "Zona $k", 'description' => 'x', 'store_id' => $a->id]);
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo tablero 2899'], ['type' => 'material', 'description' => 'x']);
        $i = InventoryItem::create(['name' => "Art $k $sufijo", 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
        InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $a->id, 'current_stock' => 3]);
        DB::table('inventory_stock_levels')->insert(['inventory_item_id' => $i->id, 'inventory_store_id' => $a->id,
            'minimo' => 5, 'maximo' => 15, 'created_at' => now(), 'updated_at' => now()]);
        InventoryMovement::create(['inventory_item_id' => $i->id, 'quantity' => 3, 'type' => 'Entrada', 'description' => 'x', 'status' => 'accepted',
            'movementable_to_id' => $a->id, 'movementable_to_type' => InventoryStore::class,
            'movementable_from_id' => $resp->id, 'movementable_from_type' => User::class]);
    }

    private function contar(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->getJson('/inventory/tablero/datos')->assertOk()->json();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $n];
    }

    public function test_tablero_hace_las_mismas_consultas_con_1_y_con_30_almacenes(): void
    {
        config(['inventario.tablero_habilitado' => true, 'inventario.ver_todos_con_permiso_de_pantalla' => false]);
        $u = $this->usuario();
        $this->actingAs($u);
        $sufijo = Str::lower(Str::random(5));

        $this->sembrar(0, $sufijo, $u);
        $this->contar(); // calienta cachés de permisos/roles
        [$uno, $qUno] = $this->contar();
        $this->assertCount(1, $uno['almacenes']);

        for ($k = 1; $k < 30; $k++) {
            $this->sembrar($k, $sufijo, $u);
        }
        [$todos, $qTodos] = $this->contar();

        $this->assertCount(30, $todos['almacenes']);
        $this->assertSame(30, $todos['resumen']['bajo_minimo']);
        $this->assertSame($qUno, $qTodos, "El Tablero hizo $qUno consultas con 1 almacén y $qTodos con 30");
    }
}
