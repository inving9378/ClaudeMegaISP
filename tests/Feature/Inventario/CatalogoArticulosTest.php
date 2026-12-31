<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\User;
use App\Services\Inventario\CatalogoArticulosService;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

class CatalogoArticulosTest extends TestCase
{
    // Base de catálogo (megaisp_test) con transacción: el helper de la tabla de existencias lee la fila del módulo en
    // `modules`, que la base que se recrea no siembra. Mismo patrón que PermisosMostradorInventarioTest.
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        $u = new User();
        $l = 'cat_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function articulo(string $n, string $clase, $min, float $existencia, InventoryStore $a): InventoryItem
    {
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo ' . $clase], ['type' => $clase, 'description' => 'x']);
        $i = InventoryItem::create(['name' => $n, 'inventory_item_type_id' => $t->id, 'middle_limit' => $min, 'high_limit' => 100, 'unidad' => 'pieza']);
        InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $a->id, 'current_stock' => $existencia]);

        return $i;
    }

    public function test_estados_busqueda_chips_y_alcance(): void
    {
        // BaseModel firma created_by con el usuario en sesión y la base de pruebas limpia tiene llaves foráneas a users:
        // se entra con un usuario creado aquí antes de crear almacén, tipos y artículos.
        $this->actingAs($this->usuario());
        $alm = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $sufijo = Str::lower(Str::random(5));
        $ok = $this->articulo("Cable $sufijo", 'material', 5, 20, $alm);
        $bajo = $this->articulo("Conector $sufijo", 'material', 10, 4, $alm);
        $cero = $this->articulo("Pinza $sufijo", 'tool', 3, 0, $alm);

        $admin = $this->usuario();
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_store_view_inventory_store', 'guard_name' => 'web']));
        $this->actingAs($admin);
        $s = new CatalogoArticulosService();

        $r = $s->listar($admin, ['q' => $sufijo]);
        $estados = collect($r['data'])->pluck('estado', 'id');
        $this->assertSame('disponible', $estados[$ok->id]);
        $this->assertSame('bajo', $estados[$bajo->id]);
        $this->assertSame('agotado', $estados[$cero->id]);

        $this->assertCount(1, $s->listar($admin, ['q' => $sufijo, 'chip' => 'herramienta'])['data']);
        $this->assertCount(2, $s->listar($admin, ['q' => $sufijo, 'chip' => 'material'])['data']);
        $this->assertEqualsCanonicalizing([$bajo->id, $cero->id], collect($s->listar($admin, ['q' => $sufijo, 'chip' => 'bajo_minimo'])['data'])->pluck('id')->all());
        $this->assertCount(3, $s->listar($admin, ['q' => $sufijo, 'almacen_id' => $alm->id])['data']);

        $ficha = $s->ficha($admin, $ok->id);
        $this->assertSame(20.0, $ficha['existencia']);
        $this->assertSame('Alm prueba', $ficha['almacenes'][0]['nombre']);
        $this->assertArrayNotHasKey('costo', $ficha);

        // Sin permiso de almacenes ni existencias a su nombre: no ve nada ni en la ficha.
        $otro = $this->usuario();
        $this->actingAs($otro);
        $this->assertCount(0, $s->listar($otro, ['q' => $sufijo])['data']);
        $this->assertSame(0.0, $s->ficha($otro, $ok->id)['existencia']);
    }

    public function test_busca_por_codigo_art_n_que_muestra_la_ficha(): void
    {
        $this->actingAs($this->usuario());
        $alm = InventoryStore::create(['name' => 'Alm codigo', 'description' => 'x']);
        $a = $this->articulo('Zzq ' . Str::lower(Str::random(6)), 'material', 5, 20, $alm);

        $admin = $this->usuario();
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'inventory_store_view_inventory_store', 'guard_name' => 'web']));
        $this->actingAs($admin);
        $s = new CatalogoArticulosService();

        foreach (['ART-' . $a->id, 'art-' . $a->id, 'art' . $a->id, 'art ' . $a->id, (string) $a->id] as $q) {
            $ids = collect($s->listar($admin, ['q' => $q])['data'])->pluck('id')->all();
            $this->assertContains($a->id, $ids, "q=$q");
        }
        $ids = collect($s->listar($admin, ['q' => 'ARTICULO'])['data'])->pluck('id')->all();
        $this->assertNotContains($a->id, $ids);
    }
}
