<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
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
 * #2914: el número de consultas de las pantallas nuevas del rediseño (E2 almacenes y zonas, E3 ficha de artículo)
 * no debe crecer con las filas. Datos genéricos de prueba, base megaisp_test con transacción.
 */
class ConteoConstanteAlmacenesFichaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    protected function setUp(): void
    {
        parent::setUp();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        config([
            'inventario.almacen_pasos_habilitado' => true,
            'inventario.ficha_articulo_completa' => true,
            'inventario.caracteristicas_articulo' => true,
            'inventario.candado_por_nivel' => false,
        ]);
    }

    private function usuario(): User
    {
        $u = new User();
        $l = 'cc_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach (['inventory_store_view_inventory_store', 'inventory_store_add_inventory_store', 'inventory_store_edit_inventory_store',
            'inventory_item_view_inventory_item', 'inventory_item_add_inventory_item', 'inventory_item_edit_inventory_item',
            'inventory_view_inventory'] as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function consultas(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    /** Agrega $n zonas al almacén, cada una con un artículo nuevo. */
    private function zonasConArticulos(InventoryStore $a, int $n, InventoryItemType $t): void
    {
        for ($i = 0; $i < $n; $i++) {
            $zona = StoreZone::create(['name' => 'Z ' . Str::random(5), 'description' => 'x', 'store_id' => $a->id]);
            $item = InventoryItem::create(['name' => 'Art ' . Str::random(5), 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
            DB::table('inventory_item_store_zones')->insert(['inventory_item_id' => $item->id, 'store_zone_id' => $zona->id,
                'inventory_store_id' => $a->id, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_almacenes_y_zonas_no_crecen_con_las_zonas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $u = $this->usuario();
        $this->actingAs($u);
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo conteo 2914'], ['type' => 'material', 'description' => 'x']);
        $a = InventoryStore::create(['name' => 'Alm conteo ' . Str::random(4), 'description' => 'x', 'user_id' => $u->id]);

        $this->zonasConArticulos($a, 1, $t);
        $this->consultas("/inventory/almacenes/{$a->id}/zonas/datos"); // calienta cachés
        $poca = $this->consultas("/inventory/almacenes/{$a->id}/zonas/datos");
        $pocaEd = $this->consultas("/inventory/almacenes/{$a->id}/datos");

        $this->zonasConArticulos($a, 29, $t);
        $mucha = $this->consultas("/inventory/almacenes/{$a->id}/zonas/datos");
        $muchaEd = $this->consultas("/inventory/almacenes/{$a->id}/datos");

        $this->assertSame($poca, $mucha, "Zonas: {$poca} consultas con 1 zona y {$mucha} con 30");
        $this->assertSame($pocaEd, $muchaEd, "Datos del almacén: {$pocaEd} vs {$muchaEd}");
    }

    public function test_ficha_de_articulo_no_crece_con_las_filas_de_sus_pestanas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->actingAs($this->usuario());
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo conteo 2914'], ['type' => 'material', 'description' => 'x']);
        $item = InventoryItem::create(['name' => 'Art ficha ' . Str::random(4), 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza', 'middle_limit' => 2, 'high_limit' => 10]);

        $agregar = function (int $n) use ($item) {
            for ($i = 0; $i < $n; $i++) {
                $alm = InventoryStore::create(['name' => 'Alm ' . Str::random(5), 'description' => 'x']);
                InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $alm->id, 'current_stock' => 4]);
                DB::table('inventory_movements')->insert(['inventory_item_id' => $item->id, 'created_by' => auth()->id(), 'type' => 'Entrada',
                    'quantity' => 4, 'description' => 'Mov', 'status' => 'accepted', 'movementable_from_type' => User::class,
                    'movementable_from_id' => auth()->id(), 'movementable_to_type' => InventoryStore::class,
                    'movementable_to_id' => $alm->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        };

        $pestanas = ['general', 'fotos', 'existencias', 'ingresos', 'proveedores', 'caracteristicas'];
        $agregar(1);
        $poca = [];
        foreach ($pestanas as $p) {
            $this->consultas("/inventory/articulo/{$item->id}/{$p}"); // calienta
            $poca[$p] = $this->consultas("/inventory/articulo/{$item->id}/{$p}");
        }
        $agregar(29);
        foreach ($pestanas as $p) {
            $mucha = $this->consultas("/inventory/articulo/{$item->id}/{$p}");
            $this->assertSame($poca[$p], $mucha, "Pestaña {$p}: {$poca[$p]} consultas con 1 fila y {$mucha} con 30");
        }
    }
}
