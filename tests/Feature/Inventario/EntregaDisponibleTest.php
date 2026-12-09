<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\EntregaMaterialService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** #2616 — disponible con fórmula única, renglones repetidos por total y error con nombre. Datos inventados. Correr SOLO por nombre de archivo. */
class EntregaDisponibleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Se fijan las claves: el .env del 80 manda en las pruebas de la mezcla.
        config(['inventario.candado_por_nivel' => false, 'inventario.entregas_habilitado' => true]);
    }

    private function u(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function item(string $nombre): InventoryItem
    {
        $autor = $this->u('Autor');
        $this->actingAs($autor);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo entrega', 'created_by' => $autor->id, 'created_at' => now(), 'updated_at' => now()]));

        return InventoryItem::create(['name' => $nombre, 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
    }

    private function stock($item, $id, $type, $n): void
    {
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type, 'current_stock' => $n]);
    }

    public function test_renglones_repetidos_se_validan_por_total_y_error_con_nombre_y_cantidades(): void
    {
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $item = $this->item('Articulo de prueba A');
        $this->stock($item, $store->id, InventoryStore::class, 8);
        $s = new EntregaMaterialService();
        $antes = DB::table('inventario_entregas')->count();

        try {
            $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 8], ['inventory_item_id' => $item->id, 'cantidad' => 1]], $op);
            $this->fail('debió fallar por el total');
        } catch (ValidationException $e) {
            $msgs = $e->errors()['lineas'];
            $this->assertSame(['No se pudo crear la entrega: Articulo de prueba A no alcanza. Pides 9, disponible 8.'], $msgs);
            $this->assertStringNotContainsString('#' . $item->id, implode(' ', $msgs));
        }
        $this->assertSame($antes, DB::table('inventario_entregas')->count(), 'no se guarda nada si no alcanza');

        // Con el total dentro del disponible, los dos renglones sí pasan.
        $id = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 7], ['inventory_item_id' => $item->id, 'cantidad' => 1]], $op);
        $this->assertSame('pendiente', $s->detalle($id)['estado']);
    }

    public function test_varios_articulos_que_no_alcanzan_se_listan_todos(): void
    {
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $a = $this->item('Articulo de prueba A');
        $b = $this->item('Articulo de prueba B');
        $this->stock($a, $store->id, InventoryStore::class, 2);
        $this->stock($b, $store->id, InventoryStore::class, 1);

        try {
            (new EntregaMaterialService())->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $a->id, 'cantidad' => 3], ['inventory_item_id' => $b->id, 'cantidad' => 2]], $op);
            $this->fail('debió fallar');
        } catch (ValidationException $e) {
            $this->assertSame([
                'No se pudo crear la entrega: Articulo de prueba A no alcanza. Pides 3, disponible 2.',
                'No se pudo crear la entrega: Articulo de prueba B no alcanza. Pides 2, disponible 1.',
            ], $e->errors()['lineas']);
        }
    }

    public function test_disponible_descuenta_apartado_y_trae_minimo_del_almacen(): void
    {
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $item = $this->item('Articulo de prueba A');
        $this->stock($item, $store->id, InventoryStore::class, 10);
        DB::table('inventory_stock_levels')->insert(['inventory_item_id' => $item->id, 'inventory_store_id' => $store->id, 'minimo' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $s = new EntregaMaterialService();

        $this->assertSame(['disponible' => 10.0, 'minimo' => 3.0], $s->disponibles('ENT', $store->id, null)[$item->id]);

        // Una entrega pendiente de aceptar aparta: la pantalla y la validación ven lo mismo.
        $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 4]], $op);
        $this->assertSame(6.0, $s->disponibles('ENT', $store->id, null)[$item->id]['disponible']);
        $this->assertSame(6.0, $s->disponible($item->id, $store->id, InventoryStore::class));
    }

    public function test_devolucion_usa_la_custodia_del_tecnico(): void
    {
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $item = $this->item('Articulo de prueba A');
        $this->stock($item, $store->id, InventoryStore::class, 50);
        $this->stock($item, $tec->id, User::class, 2);
        $s = new EntregaMaterialService();

        $d = $s->disponibles('DEV', $store->id, $tec->id);
        $this->assertSame(['disponible' => 2.0, 'minimo' => 0.0], $d[$item->id]);
        $this->assertSame([], $s->disponibles('DEV', $store->id, null));

        try {
            $s->crear('DEV', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 3]], $op);
            $this->fail('debió fallar contra la custodia');
        } catch (ValidationException $e) {
            $this->assertSame(['No se pudo crear la entrega: Articulo de prueba A no alcanza. Pides 3, disponible 2.'], $e->errors()['lineas']);
        }
    }

    public function test_sin_permiso_no_consulta_ni_crea(): void
    {
        $sin = $this->u('SinPermiso');
        $this->actingAs($sin);
        $this->getJson('/inventory/entregas/disponibles?tipo=ENT&almacen_id=1')->assertForbidden();
        $this->postJson('/inventory/entregas', ['tipo' => 'ENT', 'almacen_id' => 1, 'tecnico_id' => $sin->id, 'lineas' => [['inventory_item_id' => 1, 'cantidad' => 1]]])->assertForbidden();
    }
}
