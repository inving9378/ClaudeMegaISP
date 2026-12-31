<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\CreatesApplication;

/**
 * #3748 — Recibir (distribuir) y denegar facturas de proveedor:
 * SupplierInvoiceController::receive y deny (POST /inventory/supplier-invoice/receive|deny/{id}).
 * Recibir deja un movimiento de Entrada por almacén elegido ligado a la factura y la pasa a «dispatched»;
 * el stock se suma cuando el almacén acepta el pedido. Denegar no mueve nada. Doble recepción, rechazada.
 * Datos inventados; megaisp_test con transacción.
 */
class FacturaProveedorRecibirTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function admin(): User
    {
        $u = new User();
        $l = 'fp_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']);
        $u->assignRole('super-administrator');

        return $u;
    }

    /** @return array{0:SupplierInvoice,1:InventoryItem,2:InventoryStore,3:InventoryStore} */
    private function factura(float $cantidad = 10): array
    {
        $u = $this->admin();
        $this->actingAs($u);
        $prov = Supplier::create(['name' => 'Proveedor prueba ' . Str::random(4), 'created_by' => $u->id]);
        $a = InventoryStore::create(['name' => 'Alm A ' . Str::random(4), 'description' => 'x']);
        $b = InventoryStore::create(['name' => 'Alm B ' . Str::random(4), 'description' => 'x']);
        $t = InventoryItemType::create(['name' => 'Tipo fp ' . Str::random(5), 'type' => 'material', 'description' => 'x']);
        $i = InventoryItem::create(['name' => 'Cable prueba', 'inventory_item_type_id' => $t->id, 'middle_limit' => 1, 'high_limit' => 10, 'unidad' => 'pieza']);
        $f = SupplierInvoice::create(['supplier_id' => $prov->id, 'invoice_number' => 'FP-' . Str::random(5), 'date' => '2026-12-29', 'total' => 100, 'status' => 'pending']);
        SupplierInvoiceItem::create(['supplier_invoice_id' => $f->id, 'inventory_item_id' => $i->id, 'purchase_type' => 'unit', 'quantity' => $cantidad, 'store_price' => 10, 'total' => 100]);

        return [$f, $i, $a, $b];
    }

    private function recibir(SupplierInvoice $f, InventoryItem $i, array $reparto)
    {
        $renglon = $f->items()->first();
        $items = [];
        foreach ($reparto as $storeId => $qty) {
            $items[] = ['id' => $renglon->id, 'inventory_store_id' => $storeId, 'quantity' => $qty];
        }

        return $this->postJson("/inventory/supplier-invoice/receive/{$f->id}", ['items' => $items]);
    }

    private function existencia(InventoryItem $i, InventoryStore $s): float
    {
        return (float) InventoryItemStock::where('inventory_item_id', $i->id)
            ->where('modelable_type', InventoryStore::class)->where('modelable_id', $s->id)->sum('current_stock');
    }

    public function test_recibir_reparte_en_los_almacenes_elegidos_y_deja_movimientos(): void
    {
        [$f, $i, $a, $b] = $this->factura(10);

        $this->recibir($f, $i, [$a->id => 6, $b->id => 4])->assertOk()->assertJson(['success' => true]);

        $this->assertSame('dispatched', $f->fresh()->status);
        $movs = InventoryMovement::where('supplier_invoice_id', $f->id)->get();
        $this->assertCount(2, $movs);
        $this->assertSame(6.0, (float) $movs->firstWhere('movementable_to_id', $a->id)->quantity);
        $this->assertSame(4.0, (float) $movs->firstWhere('movementable_to_id', $b->id)->quantity);
        $this->assertSame(['Entrada'], $movs->pluck('type')->unique()->values()->all());
        $this->assertSame(['pending'], $movs->pluck('status')->unique()->values()->all());
        // Quedan pendientes de aceptación: aún no suman existencias.
        $this->assertSame(0.0, $this->existencia($i, $a));
        $this->assertSame(0.0, $this->existencia($i, $b));
    }

    public function test_aceptar_el_pedido_suma_existencias_al_almacen_elegido(): void
    {
        [$f, $i, $a, $b] = $this->factura(10);
        $this->recibir($f, $i, [$a->id => 10])->assertOk();
        $mov = InventoryMovement::where('supplier_invoice_id', $f->id)->firstOrFail();

        $this->postJson("/inventory/inventory_item_stock/accept_item_by_movement/{$mov->id}")->assertOk();

        $this->assertSame(10.0, $this->existencia($i, $a));
        $this->assertSame(0.0, $this->existencia($i, $b));
    }

    public function test_distribucion_que_no_cuadra_con_la_factura_se_rechaza_sin_mover_nada(): void
    {
        [$f, $i, $a, $b] = $this->factura(10);

        $this->recibir($f, $i, [$a->id => 6, $b->id => 3])->assertStatus(422);

        $this->assertSame('pending', $f->fresh()->status);
        $this->assertSame(0, InventoryMovement::where('supplier_invoice_id', $f->id)->count());
    }

    public function test_doble_recepcion_se_rechaza(): void
    {
        [$f, $i, $a] = $this->factura(10);
        $this->recibir($f, $i, [$a->id => 10])->assertOk();

        $this->recibir($f, $i, [$a->id => 10])->assertStatus(422);

        $this->assertSame(1, InventoryMovement::where('supplier_invoice_id', $f->id)->count());
        $this->assertSame('dispatched', $f->fresh()->status);
    }

    public function test_rechazar_no_mueve_stock_ni_deja_movimientos(): void
    {
        [$f, $i, $a] = $this->factura(10);

        $this->postJson("/inventory/supplier-invoice/deny/{$f->id}")->assertOk()->assertJson(['success' => true]);

        $this->assertSame('denied', $f->fresh()->status);
        $this->assertSame(0, InventoryMovement::where('supplier_invoice_id', $f->id)->count());
        $this->assertSame(0.0, $this->existencia($i, $a));
    }

    public function test_factura_denegada_ya_no_se_puede_recibir_ni_denegar_otra_vez(): void
    {
        [$f, $i, $a] = $this->factura(10);
        $this->postJson("/inventory/supplier-invoice/deny/{$f->id}")->assertOk();

        $this->recibir($f, $i, [$a->id => 10])->assertStatus(422);
        $this->postJson("/inventory/supplier-invoice/deny/{$f->id}")->assertStatus(422);

        $this->assertSame('denied', $f->fresh()->status);
        $this->assertSame(0, InventoryMovement::where('supplier_invoice_id', $f->id)->count());
    }
}
