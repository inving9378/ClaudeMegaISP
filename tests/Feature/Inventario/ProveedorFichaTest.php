<?php

namespace Tests\Feature\Inventario;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\ProveedorFichaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/** #2539 (E5 de #2516) — Ficha de proveedor con «Por recoger» y «Registrar ingreso» con zona. Datos genéricos. */
class ProveedorFichaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(array $permisos = []): User
    {
        $u = new User();
        $l = 'prv_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function permisosCompletos(): array
    {
        // Ver todos los almacenes: el acceso por almacén/nivel (#2374/#2375) no es lo que se prueba aquí.
        return ['inventory_supplier_view_supplier', 'inventory_supplier_invoice_edit_supplier_invoice', 'inventory_store_view_all'];
    }

    private function articulo(string $nombre): InventoryItem
    {
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo proveedor prueba'], ['type' => 'material', 'description' => 'x']);

        return InventoryItem::create(['name' => $nombre, 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
    }

    private function proveedor(User $u, string $nombre = 'Proveedor genérico'): Supplier
    {
        $id = DB::table('suppliers')->insertGetId(['name' => $nombre, 'status' => 'active', 'created_by' => $u->id,
            'created_at' => now(), 'updated_at' => now()]);

        return Supplier::find($id);
    }

    /** @return array{0:int,1:array<int>} id de compra e ids de renglones */
    private function compra(User $u, Supplier $p, string $estado, string $fecha, array $renglones): array
    {
        $f = DB::table('supplier_invoices')->insertGetId(['supplier_id' => $p->id, 'invoice_number' => 'F-' . Str::random(5),
            'date' => $fecha, 'total' => 0, 'status' => $estado, 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        foreach ($renglones as [$articulo, $cant]) {
            $ids[] = DB::table('supplier_invoice_items')->insertGetId(['supplier_invoice_id' => $f, 'inventory_item_id' => $articulo->id,
                'quantity' => $cant, 'store_price' => 0, 'total' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$f, $ids];
    }

    private function almacenConZona(): array
    {
        $a = InventoryStore::create(['name' => 'Almacén prueba ' . Str::random(4), 'description' => 'x']);
        $z = DB::table('store_zones')->insertGetId(['name' => 'Zona A', 'description' => 'x', 'store_id' => (string) $a->id,
            'created_at' => now(), 'updated_at' => now()]);

        return [$a, $z];
    }

    public function test_clave_apagada_deja_todo_igual(): void
    {
        config(['inventario.proveedor_ficha_habilitado' => false]);
        $u = $this->usuario($this->permisosCompletos());
        $p = $this->proveedor($u);
        $this->actingAs($u);
        $antes = DB::table('inventory_movements')->count();

        $this->get('/inventory/proveedores/ficha/' . $p->id)->assertNotFound();
        $this->getJson('/inventory/proveedores/ficha/' . $p->id . '/por_recoger')->assertNotFound();
        $this->get('/inventory/proveedores/ingreso')->assertNotFound();
        $this->postJson('/inventory/proveedores/ingreso', ['almacen_id' => 1, 'proveedor_id' => $p->id, 'fecha' => '2026-01-01',
            'renglones' => [['articulo_id' => 1, 'cantidad' => 1]]])->assertNotFound();

        $this->assertSame($antes, DB::table('inventory_movements')->count());
    }

    public function test_resumen_por_recoger_cuadra_con_los_datos(): void
    {
        config(['inventario.proveedor_ficha_habilitado' => true]);
        $u = $this->usuario($this->permisosCompletos());
        $this->actingAs($u); // BaseModel sella created_by con el usuario en sesión (FK a users).
        $p = $this->proveedor($u);
        $cable = $this->articulo('Cable prueba');
        $caja = $this->articulo('Caja prueba');
        [$vieja, [$r1, $r2]] = $this->compra($u, $p, 'pending', '2026-01-05', [[$cable, 10], [$caja, 4]]);
        [$nueva] = $this->compra($u, $p, 'dispatched', '2026-02-10', [[$cable, 3]]);
        [$completa, [$r4]] = $this->compra($u, $p, 'dispatched', '2026-01-01', [[$caja, 2]]);
        $this->compra($u, $p, 'received', '2025-12-01', [[$caja, 9]]); // no cuenta: ya recibida
        $this->compra($u, $p, 'cancelled', '2025-11-01', [[$caja, 9]]); // no cuenta: cancelada

        // Recogido: 4 de cable en la vieja; la «completa» ya se recogió entera.
        foreach ([[$r1, $vieja, $cable, 4], [$r4, $completa, $caja, 2]] as [$ren, $comp, $art, $cant]) {
            DB::table('inventory_movements')->insert(['inventory_item_id' => $art->id, 'quantity' => $cant, 'type' => C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
                'description' => 'x', 'status' => C::INVENTORY_MOVEMENT_ACCEPTED, 'supplier_invoice_id' => $comp, 'supplier_invoice_item_id' => $ren, 'created_by' => $u->id,
                'movementable_to_id' => 0, 'movementable_to_type' => InventoryStore::class, 'movementable_from_id' => $p->id, 'movementable_from_type' => Supplier::class,
                'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($u);
        $json = $this->getJson('/inventory/proveedores/ficha/' . $p->id . '/por_recoger')->assertOk()->json();

        $this->assertSame(2, $json['resumen']['compras']);
        $this->assertSame($vieja, $json['resumen']['mas_antigua']['id']);
        $this->assertSame([$vieja, $nueva], array_column($json['compras'], 'id'));
        $renglones = collect($json['compras'][0]['renglones'])->keyBy('id');
        $this->assertEquals(10, $renglones[$r1]['comprado']);
        $this->assertEquals(4, $renglones[$r1]['recogido']);
        $this->assertEquals(6, $renglones[$r1]['falta']);
        $this->assertEquals(4, $renglones[$r2]['falta']);

        $this->get('/inventory/proveedores/ficha/' . $p->id)->assertOk()->assertSee('Por recoger');
    }

    public function test_ingreso_crea_movimiento_y_existencia_en_su_zona(): void
    {
        // Claves fijadas: el .env del 80 las lee la prueba (candado por nivel encendido allá).
        config(['inventario.proveedor_ficha_habilitado' => true, 'inventario.candado_por_nivel' => false]);
        $u = $this->usuario($this->permisosCompletos());
        $this->actingAs($u); // BaseModel sella created_by con el usuario en sesión (FK a users).
        $p = $this->proveedor($u);
        $cable = $this->articulo('Cable ingreso prueba');
        [$compra, [$ren]] = $this->compra($u, $p, 'pending', '2026-03-01', [[$cable, 5]]);
        [$a, $zona] = $this->almacenConZona();
        $this->actingAs($u);

        $res = $this->postJson('/inventory/proveedores/ingreso', ['almacen_id' => $a->id, 'proveedor_id' => $p->id, 'fecha' => '2026-03-02',
            'nota' => 'Nota 123', 'renglones' => [['articulo_id' => $cable->id, 'zona_id' => $zona, 'cantidad' => 3, 'compra_renglon_id' => $ren]]])
            ->assertOk()->json();

        $mov = DB::table('inventory_movements')->where('id', $res['movimientos'][0])->first();
        $this->assertSame(C::INVENTORY_MOVEMENT_TYPE_ENTRADA, $mov->type);
        $this->assertSame(C::INVENTORY_MOVEMENT_ACCEPTED, $mov->status);
        $this->assertEquals(3, $mov->quantity);
        $this->assertSame($zona, (int) $mov->store_zone_id);
        $this->assertSame($ren, (int) $mov->supplier_invoice_item_id);
        $this->assertEquals(3, DB::table('inventory_item_stocks')->where(['inventory_item_id' => $cable->id,
            'modelable_type' => InventoryStore::class, 'modelable_id' => $a->id])->value('current_stock'));
        $this->assertEquals(3, DB::table('inventory_item_store_zones')->where(['inventory_item_id' => $cable->id,
            'store_zone_id' => $zona, 'inventory_store_id' => $a->id])->value('quantity'));

        // Lo recogido baja la falta y el estado/total de la compra no se tocan.
        $pr = app(ProveedorFichaService::class)->porRecoger($p->id);
        $this->assertEquals(2, $pr['compras'][0]['renglones'][0]['falta']);
        $this->assertSame('pending', DB::table('supplier_invoices')->where('id', $compra)->value('status'));

        // No deja recoger más de lo que falta.
        $this->postJson('/inventory/proveedores/ingreso', ['almacen_id' => $a->id, 'proveedor_id' => $p->id, 'fecha' => '2026-03-02',
            'renglones' => [['articulo_id' => $cable->id, 'zona_id' => $zona, 'cantidad' => 5, 'compra_renglon_id' => $ren]]])
            ->assertStatus(422);
    }

    public function test_zona_de_otro_almacen_se_rechaza(): void
    {
        config(['inventario.proveedor_ficha_habilitado' => true, 'inventario.candado_por_nivel' => false]);
        $u = $this->usuario($this->permisosCompletos());
        $this->actingAs($u); // BaseModel sella created_by con el usuario en sesión (FK a users).
        $p = $this->proveedor($u);
        $cable = $this->articulo('Cable zona prueba');
        [$a] = $this->almacenConZona();
        [, $zonaAjena] = $this->almacenConZona();
        $this->actingAs($u);
        $antes = DB::table('inventory_movements')->count();

        $this->postJson('/inventory/proveedores/ingreso', ['almacen_id' => $a->id, 'proveedor_id' => $p->id, 'fecha' => '2026-03-02',
            'renglones' => [['articulo_id' => $cable->id, 'zona_id' => $zonaAjena, 'cantidad' => 1]]])->assertStatus(422);
        $this->assertSame($antes, DB::table('inventory_movements')->count());
    }
}
