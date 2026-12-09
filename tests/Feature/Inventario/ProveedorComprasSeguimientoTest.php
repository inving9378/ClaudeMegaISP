<?php

namespace Tests\Feature\Inventario;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/** #2541 (E6 de #2516) — «Pagado» y «recogido» por renglón y ubicación del proveedor. Datos genéricos. */
class ProveedorComprasSeguimientoTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(): User
    {
        $u = new User();
        $l = 'pcs_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach (['inventory_supplier_view_supplier', 'inventory_supplier_edit_supplier', 'inventory_supplier_invoice_edit_supplier_invoice', 'inventory_store_view_all'] as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function claves(bool $seguimiento): void
    {
        // Fijadas aquí: el .env del 80 lo leen las pruebas.
        config(['inventario.proveedor_ficha_habilitado' => true, 'inventario.compras_seguimiento_habilitado' => $seguimiento,
            'inventario.candado_por_nivel' => false]);
    }

    /** @return array{0:Supplier,1:int,2:int,3:int,4:InventoryItem} proveedor, compra, renglón A (10), renglón B (4), artículo */
    private function escenario(User $u): array
    {
        $this->actingAs($u);
        $pid = DB::table('suppliers')->insertGetId(['name' => 'Proveedor genérico', 'status' => 'active', 'created_by' => $u->id,
            'created_at' => now(), 'updated_at' => now()]);
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo seguimiento prueba'], ['type' => 'material', 'description' => 'x']);
        $art = InventoryItem::create(['name' => 'Artículo seguimiento', 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
        $f = DB::table('supplier_invoices')->insertGetId(['supplier_id' => $pid, 'invoice_number' => 'F-' . Str::random(5),
            'date' => '2026-01-05', 'total' => 100, 'status' => 'pending', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        foreach ([10, 4] as $cant) {
            $ids[] = DB::table('supplier_invoice_items')->insertGetId(['supplier_invoice_id' => $f, 'inventory_item_id' => $art->id,
                'quantity' => $cant, 'store_price' => 5, 'total' => 50, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [Supplier::find($pid), $f, $ids[0], $ids[1], $art];
    }

    public function test_clave_apagada_deja_todo_igual(): void
    {
        $this->claves(false);
        $u = $this->usuario();
        [$p, , $a] = $this->escenario($u);
        DB::table('supplier_invoice_items')->where('id', $a)->update(['pagado' => true, 'recogido_cantidad' => 10]);

        $this->postJson("/inventory/proveedores/renglon/$a/pagado", ['pagado' => true])->assertNotFound();
        $this->postJson("/inventory/proveedores/renglon/$a/recogido", ['cantidad' => 1])->assertNotFound();
        $this->postJson("/inventory/proveedores/ficha/{$p->id}/ubicacion", ['latitud' => 20, 'longitud' => -100])->assertNotFound();

        // La marca manual no cuenta y la respuesta no trae campos nuevos.
        $json = $this->getJson("/inventory/proveedores/ficha/{$p->id}/por_recoger")->assertOk()->json();
        $this->assertArrayNotHasKey('pagado_sin_recoger', $json['resumen']);
        $ren = collect($json['compras'][0]['renglones'])->keyBy('id');
        $this->assertEquals(10, $ren[$a]['falta']);
        $this->assertArrayNotHasKey('pagado', $ren[$a]);
        $this->get('/inventory/proveedores/ficha/' . $p->id)->assertOk()->assertDontSee('id="ip-mapa"', false);
        $this->assertNull(DB::table('suppliers')->where('id', $p->id)->value('latitud'));
    }

    public function test_marcar_pagado_y_recogido_cuadra_el_resumen(): void
    {
        $this->claves(true);
        $u = $this->usuario();
        [$p, $f, $a, $b, $art] = $this->escenario($u);
        $antesMov = DB::table('inventory_movements')->count();

        $this->postJson("/inventory/proveedores/renglon/$a/pagado", ['pagado' => true, 'fecha' => '2026-01-06'])->assertOk()
            ->assertJsonPath('renglon.pagado', true)->assertJsonPath('renglon.pagado_fecha', '2026-01-06');
        $this->postJson("/inventory/proveedores/renglon/$b/pagado", ['pagado' => true])->assertOk();

        $r = $this->getJson("/inventory/proveedores/ficha/{$p->id}/por_recoger")->json('resumen');
        $this->assertSame(['renglones' => 2, 'compras' => 1], $r['pagado_sin_recoger']);

        // Recoger completo B: sale de «pagado sin recoger»; A parcial sigue contando.
        $this->postJson("/inventory/proveedores/renglon/$b/recogido", ['cantidad' => 4, 'fecha' => '2026-01-07'])->assertOk()
            ->assertJsonPath('renglon.falta', 0);
        $this->postJson("/inventory/proveedores/renglon/$a/recogido", ['cantidad' => 3])->assertOk()->assertJsonPath('renglon.falta', 7);
        $json = $this->getJson("/inventory/proveedores/ficha/{$p->id}/por_recoger")->json();
        $this->assertSame(['renglones' => 1, 'compras' => 1], $json['resumen']['pagado_sin_recoger']);
        $ren = collect($json['compras'][0]['renglones'])->keyBy('id');
        $this->assertEquals(3, $ren[$a]['recogido']);
        $this->assertSame('2026-01-07', DB::table('supplier_invoice_items')->where('id', $b)->value('recogido_fecha'));

        // Un ingreso al almacén de lo mismo ya marcado no se cuenta dos veces (se toma el mayor).
        DB::table('inventory_movements')->insert(['inventory_item_id' => $art->id, 'quantity' => 2, 'type' => C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
            'description' => 'x', 'status' => C::INVENTORY_MOVEMENT_ACCEPTED, 'supplier_invoice_id' => $f, 'supplier_invoice_item_id' => $a, 'created_by' => $u->id,
            'movementable_to_id' => 0, 'movementable_to_type' => InventoryStore::class, 'movementable_from_id' => $p->id, 'movementable_from_type' => Supplier::class,
            'created_at' => now(), 'updated_at' => now()]);
        $ren = collect($this->getJson("/inventory/proveedores/ficha/{$p->id}/por_recoger")->json('compras.0.renglones'))->keyBy('id');
        $this->assertEquals(7, $ren[$a]['falta']);

        // No pasa de lo comprado; quitar pagado lo saca del resumen.
        $this->postJson("/inventory/proveedores/renglon/$a/recogido", ['cantidad' => 11])->assertStatus(422);
        $this->postJson("/inventory/proveedores/renglon/$a/pagado", ['pagado' => false])->assertOk()->assertJsonPath('renglon.pagado_fecha', null);
        $this->assertSame(['renglones' => 0, 'compras' => 0], $this->getJson("/inventory/proveedores/ficha/{$p->id}/por_recoger")->json('resumen.pagado_sin_recoger'));

        // «Pagado» es solo informativo: ni montos ni estado de la compra ni movimientos cambian por marcarlo.
        $this->assertEquals(100, DB::table('supplier_invoices')->where('id', $f)->value('total'));
        $this->assertSame('pending', DB::table('supplier_invoices')->where('id', $f)->value('status'));
        $this->assertEquals(50, DB::table('supplier_invoice_items')->where('id', $a)->value('total'));
        $this->assertSame($antesMov + 1, DB::table('inventory_movements')->count());
    }

    public function test_ubicacion_del_proveedor_se_guarda_y_se_muestra(): void
    {
        $this->claves(true);
        $u = $this->usuario();
        [$p] = $this->escenario($u);

        $this->postJson("/inventory/proveedores/ficha/{$p->id}/ubicacion", ['latitud' => 95, 'longitud' => -100])->assertStatus(422);
        $this->postJson("/inventory/proveedores/ficha/{$p->id}/ubicacion", ['latitud' => 19.4326077, 'longitud' => -99.133208])->assertOk()
            ->assertJsonPath('latitud', 19.4326077);
        $this->get('/inventory/proveedores/ficha/' . $p->id)->assertOk()->assertSee('id="ip-mapa"', false)->assertSee('19.432608');

        $this->postJson("/inventory/proveedores/ficha/{$p->id}/ubicacion", ['latitud' => null, 'longitud' => null])->assertOk();
        $this->assertNull(DB::table('suppliers')->where('id', $p->id)->value('latitud'));
    }
}
