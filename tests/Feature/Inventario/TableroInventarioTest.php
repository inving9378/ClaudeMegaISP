<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\StoreZone;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\TableroInventarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/** #2517 — Tablero general de inventario y menú ordenado, detrás de inventario.tablero_habilitado. Datos genéricos. */
class TableroInventarioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos = []): User
    {
        $u = new User();
        $l = 'tab_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function almacen(string $nombre, ?User $resp = null): InventoryStore
    {
        return InventoryStore::create(['name' => $nombre, 'description' => 'x', 'user_id' => $resp?->id]);
    }

    private function existencia(InventoryStore $a, string $articulo, float $cant, ?float $minimo = null): InventoryItem
    {
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo tablero'], ['type' => 'material', 'description' => 'x']);
        $i = InventoryItem::create(['name' => $articulo, 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
        InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $a->id, 'current_stock' => $cant]);
        if ($minimo !== null) {
            DB::table('inventory_stock_levels')->insert(['inventory_item_id' => $i->id, 'inventory_store_id' => $a->id,
                'minimo' => $minimo, 'maximo' => $minimo * 3, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $i;
    }

    public function test_clave_apagada_da_404_y_el_menu_queda_igual(): void
    {
        config(['inventario.tablero_habilitado' => false]);
        $u = $this->usuario(['inventory_view_inventory', 'inventory_item_view_inventory_item', 'inventory_store_view_inventory_store']);
        $this->actingAs($u);

        $this->get('/inventory/tablero')->assertNotFound();
        $this->getJson('/inventory/tablero/datos')->assertNotFound();

        $menu = view('module-sidebar.inventario', ['item' => (object) []])->render();
        $this->assertStringContainsString('Tipo de Artículos', $menu);
        $this->assertStringNotContainsString('/inventory/tablero', $menu);
    }

    public function test_menu_ordenado_con_clave_encendida(): void
    {
        config(['inventario.tablero_habilitado' => true, 'inventario.entregas_habilitado' => true, 'inventario.alertas_minimo.activo' => true]);
        $u = $this->usuario(['inventory_view_inventory', 'inventory_item_view_inventory_item', 'inventory_store_view_inventory_store',
            'inventory_movement_view_inventory_movement', 'inventory_supplier_view_supplier', 'inventory_valuation_view_inventory_valuation']);
        $this->actingAs($u);

        $menu = view('module-sidebar.inventario', ['item' => (object) []])->render();
        $orden = ['/inventory/tablero', '/inventory/inventory_store', '/inventory/inventory_item_stock', '/inventory/inventory_movement',
            '/inventory/entregas', '/inventory/supplier', '/inventory/por_reabastecer', '/inventory/inventory-valuation'];
        $pos = array_map(fn ($u) => strpos($menu, url($u) . '"'), $orden);
        foreach ($pos as $k => $p) {
            $this->assertNotFalse($p, "Falta {$orden[$k]} en el menú");
        }
        $ordenado = $pos;
        sort($ordenado);
        $this->assertSame($ordenado, $pos, 'El menú no respeta el orden aprobado');

        // Con las claves de entregas y por reabastecer apagadas, sus entradas no aparecen.
        config(['inventario.entregas_habilitado' => false, 'inventario.alertas_minimo.activo' => false]);
        $menu = view('module-sidebar.inventario', ['item' => (object) []])->render();
        $this->assertStringNotContainsString(url('/inventory/entregas') . '"', $menu);
        $this->assertStringNotContainsString(url('/inventory/por_reabastecer') . '"', $menu);
    }

    public function test_datos_del_tablero_y_alcance_por_almacen(): void
    {
        config(['inventario.tablero_habilitado' => true, 'inventario.ver_todos_con_permiso_de_pantalla' => false]);
        $resp = $this->usuario(['inventory_view_inventory', 'inventory_store_view_inventory_store']);
        $this->actingAs($resp);
        $sufijo = Str::lower(Str::random(5));
        $a = $this->almacen("Alm A $sufijo", $resp);
        $b = $this->almacen("Alm B $sufijo");
        StoreZone::create(['name' => 'Zona 1', 'description' => 'x', 'store_id' => $a->id]);
        StoreZone::create(['name' => 'Zona 2', 'description' => 'x', 'store_id' => $a->id]);
        $cable = $this->existencia($a, "Cable $sufijo", 20, 5);
        $this->existencia($a, "Conector $sufijo", 2, 10);   // bajo mínimo
        $this->existencia($b, "Pinza $sufijo", 1, 3);       // bajo mínimo en el almacén que no ve
        InventoryMovement::create(['inventory_item_id' => $cable->id, 'quantity' => 4, 'type' => 'Entrada', 'description' => 'x', 'status' => 'accepted',
            'movementable_to_id' => $a->id, 'movementable_to_type' => InventoryStore::class,
            'movementable_from_id' => $resp->id, 'movementable_from_type' => User::class]);

        $r = $this->getJson('/inventory/tablero/datos')->assertOk()->json();

        // Solo ve su almacén (responsable), no el ajeno.
        $this->assertSame([$a->id], array_column($r['almacenes'], 'id'));
        $t = $r['almacenes'][0];
        $this->assertSame(2, $t['articulos']);
        $this->assertEquals(22, $t['unidades']);
        $this->assertSame(2, $t['zonas']);
        $this->assertSame(1, $t['bajo_minimo']);
        $this->assertSame(1, $r['resumen']['almacenes']);
        $this->assertSame(1, $r['resumen']['bajo_minimo']);
        $this->assertSame('entrada', $r['movimientos'][0]['tipo']);
        $this->assertSame("Alm A $sufijo", $r['movimientos'][0]['almacen']);

        // Pantalla con la clave encendida.
        $this->get('/inventory/tablero')->assertOk()->assertSee('Tablero de inventario')->assertSee('Todos los almacenes');
    }

    public function test_consultas_agregadas_sin_n_mas_1(): void
    {
        config(['inventario.tablero_habilitado' => true]);
        $u = $this->usuario(['inventory_store_view_inventory_store']);
        $this->actingAs($u);
        $svc = new TableroInventarioService();
        $sufijo = Str::lower(Str::random(5));
        $this->existencia($this->almacen("Uno $sufijo", $u), "Art $sufijo", 3, 1);

        $contar = function () use ($svc, $u) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $svc->datos($u);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $contar(); // calienta cachés de permisos/roles: no cuentan como consultas del tablero
        $antes = $contar();
        for ($k = 0; $k < 5; $k++) {
            $this->existencia($this->almacen("Más $k $sufijo", $u), "Art $k $sufijo", 3, 5);
        }
        $this->assertSame($antes, $contar(), 'El número de consultas no debe crecer con los almacenes');
    }
}
