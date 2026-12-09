<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\CompraSaldoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/** #2612 — Compras: material pedido y recibido, abonos y saldo con el proveedor. Datos y montos inventados. */
class ComprasSaldoProveedorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private const PERMISOS = ['inventory_supplier_invoice_view_supplier_invoice', 'inventory_supplier_invoice_edit_supplier_invoice',
        'inventory_supplier_invoice_cancelar_movimiento', 'inventory_store_view_all'];

    private function claves(bool $on = true): void
    {
        // Fijadas aquí: el .env del 80 lo leen las pruebas.
        config(['inventario.compras_saldos_habilitado' => $on, 'inventario.candado_por_nivel' => false]);
    }

    private function usuario(array $permisos = self::PERMISOS): User
    {
        $u = new User();
        $l = 'csp_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach ($permisos as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    private function almacen(): int
    {
        return InventoryStore::create(['name' => 'Almacén compras ' . Str::random(4), 'description' => 'x'])->id;
    }

    /** Compra con renglones [cantidad, precio] → [compraId, [renglónIds], [artículoIds]]. */
    private function compra(User $u, array $renglones): array
    {
        $this->actingAs($u);
        $pid = DB::table('suppliers')->insertGetId(['name' => 'Proveedor genérico ' . Str::random(4), 'status' => 'active',
            'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo compras prueba'], ['type' => 'material', 'description' => 'x']);
        $total = 0;
        foreach ($renglones as [$c, $p]) {
            $total += $c * $p;
        }
        $f = DB::table('supplier_invoices')->insertGetId(['supplier_id' => $pid, 'invoice_number' => 'F-' . Str::random(5),
            'date' => '2026-01-05', 'total' => $total, 'status' => 'pending', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        $arts = [];
        foreach ($renglones as $k => [$c, $p]) {
            $art = InventoryItem::create(['name' => 'Artículo compra ' . $k . Str::random(3), 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
            $arts[] = $art->id;
            $ids[] = DB::table('supplier_invoice_items')->insertGetId(['supplier_invoice_id' => $f, 'inventory_item_id' => $art->id,
                'quantity' => $c, 'store_price' => $p, 'total' => $c * $p, 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$f, $ids, $arts];
    }

    private function recibir(int $f, int $almacen, array $renglones)
    {
        return $this->postJson("/inventory/compras/$f/recepcion", ['fecha' => '2026-01-10', 'almacen_id' => $almacen,
            'renglones' => array_map(fn ($r) => ['renglon_id' => $r[0], 'cantidad' => $r[1], 'precio_unitario' => $r[2] ?? null], $renglones)]);
    }

    private function abonar(int $f, $monto)
    {
        return $this->postJson("/inventory/compras/$f/abono", ['fecha' => '2026-01-06', 'forma' => 'transferencia', 'monto' => $monto]);
    }

    private function stock(int $art, int $almacen): float
    {
        return (float) DB::table('inventory_item_stocks')->where(['inventory_item_id' => $art, 'modelable_type' => InventoryStore::class,
            'modelable_id' => $almacen])->value('current_stock');
    }

    public function test_clave_apagada_da_404_y_compras_abre_la_lista_vieja(): void
    {
        $this->claves(false);
        $u = $this->usuario();
        [$f] = $this->compra($u, [[2, 10]]);
        $this->get('/inventory/compras')->assertNotFound();
        $this->getJson("/inventory/compras/$f/datos")->assertNotFound();
        $this->abonar($f, 5)->assertNotFound();
        $this->assertSame(0, DB::table('inventario_compra_abonos')->where('supplier_invoice_id', $f)->count());
    }

    public function test_saldo_a_favor_con_material_pendiente(): void
    {
        // Pedido de 20 a $800, abonado $16,000, recibidos 17 → valor recibido $13,600; a favor $2,400; pendiente 3.
        $this->claves();
        $u = $this->usuario();
        $al = $this->almacen();
        [$f, [$r], [$art]] = $this->compra($u, [[20, 800]]);

        $this->abonar($f, '16000')->assertOk();
        $this->recibir($f, $al, [[$r, 17]])->assertOk();

        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $this->assertSame('13600.00', $d['compra']['valor_recibido']);
        $this->assertSame('16000.00', $d['compra']['abonado']);
        $this->assertSame('-2400.00', $d['compra']['saldo']);
        $this->assertSame(['tipo' => 'favor', 'texto' => 'A tu favor', 'monto' => '2400.00'], $d['compra']['saldo_texto']);
        $this->assertEquals(3, $d['material'][0]['pendiente']);
        $this->assertEquals(3, $d['compra']['pendiente']);
        $this->assertSame('material_pendiente', $d['compra']['estado']['clave']);
        $this->assertEquals(17, $this->stock($art, $al));
    }

    public function test_saldo_en_contra_con_excedente_y_precio_de_recepcion(): void
    {
        // $16,000 abonados y llegan piezas por $30,000 → «Le debes $14,000» y excedente visible.
        $this->claves();
        $u = $this->usuario();
        $al = $this->almacen();
        [$f, [$r]] = $this->compra($u, [[10, 800]]);

        $this->abonar($f, 16000)->assertOk();
        $this->recibir($f, $al, [[$r, 25, 1200]])->assertOk();

        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $this->assertSame('30000.00', $d['compra']['valor_recibido']);
        $this->assertSame('14000.00', $d['compra']['saldo']);
        $this->assertSame('debes', $d['compra']['saldo_texto']['tipo']);
        $this->assertEquals(15, $d['material'][0]['excedente']);
        $this->assertEquals(0, $d['material'][0]['pendiente']);
        $this->assertSame('pagada_recogida', $d['compra']['estado']['clave']);
    }

    public function test_recepcion_parcial_en_dos_entregas_y_existencias_solo_al_recibir(): void
    {
        $this->claves();
        $u = $this->usuario();
        $al = $this->almacen();
        [$f, [$a, $b], [$artA, $artB]] = $this->compra($u, [[10, 5], [4, 2.5]]);

        $this->assertEquals(0, $this->stock($artA, $al), 'Crear la compra no sube existencias');
        $this->recibir($f, $al, [[$a, 6], [$b, 0]])->assertOk();
        $this->recibir($f, $al, [[$a, 4], [$b, 4]])->assertOk();

        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $m = collect($d['material'])->keyBy('id');
        $this->assertEquals(10, $m[$a]['recibido']);
        $this->assertEquals(0, $m[$a]['pendiente']);
        $this->assertEquals(4, $m[$b]['recibido']);
        $this->assertCount(2, $d['recepciones']);
        $this->assertCount(1, $d['recepciones'][1]['renglones'], 'Cantidad 0 no crea renglón');
        $this->assertSame('60.00', $d['compra']['valor_recibido']);
        $this->assertEquals(10, $this->stock($artA, $al));
        $this->assertEquals(4, $this->stock($artB, $al));
    }

    public function test_cancelar_recepcion_revierte_existencias_con_movimiento_inverso(): void
    {
        $this->claves();
        $u = $this->usuario();
        $al = $this->almacen();
        [$f, [$r], [$art]] = $this->compra($u, [[10, 5]]);
        $rid = $this->recibir($f, $al, [[$r, 7]])->assertOk()->json('recepcion_id');
        $movs = DB::table('inventory_movements')->where('supplier_invoice_item_id', $r)->count();

        $this->postJson("/inventory/compras/$f/recepcion/$rid/cancelar", ['motivo' => 'Se capturó en la compra equivocada'])->assertOk();

        $this->assertEquals(0, $this->stock($art, $al));
        $this->assertSame($movs + 1, DB::table('inventory_movements')->where('supplier_invoice_item_id', $r)->count(), 'Nada se borra: hay movimiento inverso');
        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $this->assertEquals(0, $d['material'][0]['recibido']);
        $this->assertEquals(10, $d['material'][0]['pendiente']);
        $this->assertNotNull($d['recepciones'][0]['cancelada']);
        $this->postJson("/inventory/compras/$f/recepcion/$rid/cancelar", ['motivo' => 'otra vez'])->assertStatus(422);
        $this->assertTrue(DB::table('activity_log')->where('log_name', 'inventario_compras')->where('description', 'Recepción cancelada')->exists());
    }

    public function test_abono_y_cancelacion_de_abono_con_bitacora(): void
    {
        $this->claves();
        $u = $this->usuario();
        [$f] = $this->compra($u, [[3, 100]]);
        $id = $this->abonar($f, '120.50')->assertOk()->json('abono_id');
        $this->abonar($f, 100)->assertOk();

        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $this->assertSame('220.50', $d['compra']['abonado']);
        $this->assertSame('pago_parcial', $d['compra']['estado']['clave']);

        $this->postJson("/inventory/compras/$f/abono/$id/cancelar", ['motivo' => 'Capturado dos veces'])->assertOk();
        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $this->assertSame('100.00', $d['compra']['abonado']);
        $this->assertSame(2, DB::table('inventario_compra_abonos')->where('supplier_invoice_id', $f)->count(), 'El abono no se borra');
        $this->assertNotNull(collect($d['abonos'])->firstWhere('id', $id)['cancelado']);
        $this->assertSame(3, DB::table('activity_log')->where('log_name', 'inventario_compras')->where('subject_id', $f)->count());
    }

    public function test_validaciones_en_servidor(): void
    {
        $this->claves();
        $u = $this->usuario();
        $al = $this->almacen();
        [$f, [$r]] = $this->compra($u, [[5, 10]]);
        [$otra, [$ajeno]] = $this->compra($u, [[1, 1]]);

        $this->abonar($f, 0)->assertStatus(422);
        $this->abonar($f, -5)->assertStatus(422);
        $this->abonar($f, '10.555')->assertStatus(422);
        $this->postJson("/inventory/compras/$f/abono", ['fecha' => '2026-01-06', 'forma' => 'cheque-raro', 'monto' => 5])->assertStatus(422);
        $this->recibir($f, $al, [[$r, -1]])->assertStatus(422);
        $this->recibir($f, $al, [[$r, 0]])->assertStatus(422);
        $this->recibir($f, $al, [[$ajeno, 1]])->assertStatus(422);
        $this->assertSame(0, DB::table('inventario_compra_recepciones')->where('supplier_invoice_id', $f)->count());
    }

    public function test_permisos_negados(): void
    {
        $this->claves();
        $dueno = $this->usuario();
        [$f] = $this->compra($dueno, [[2, 10]]);
        $aid = $this->abonar($f, 5)->assertOk()->json('abono_id');

        $solo = $this->usuario(['inventory_supplier_invoice_view_supplier_invoice']);
        $this->actingAs($solo);
        $this->getJson("/inventory/compras/$f/datos")->assertOk();
        $this->abonar($f, 5)->assertForbidden();
        $this->postJson("/inventory/compras/$f/abono/$aid/cancelar", ['motivo' => 'sin permiso'])->assertForbidden();

        $sinCancelar = $this->usuario(['inventory_supplier_invoice_view_supplier_invoice', 'inventory_supplier_invoice_edit_supplier_invoice']);
        $this->actingAs($sinCancelar);
        $this->abonar($f, 5)->assertOk();
        $this->postJson("/inventory/compras/$f/abono/$aid/cancelar", ['motivo' => 'sin permiso'])->assertForbidden();
    }

    public function test_compra_sin_recepciones_ni_abonos_y_filtros(): void
    {
        $this->claves();
        $u = $this->usuario();
        [$f] = $this->compra($u, [[2, 10.25], [1, 3]]);

        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        $this->assertTrue($d['compra']['sin_movimiento']);
        $this->assertSame('pendiente', $d['compra']['estado']['clave']);
        $this->assertSame('gris', $d['compra']['estado']['color']);
        $this->assertSame('0.00', $d['compra']['saldo']);
        $this->assertSame(['20.50', '3.00'], array_column($d['material'], 'subtotal'));
        $this->assertEquals(3, $d['compra']['piezas']);
        $this->assertSame(2, $d['compra']['renglones']);

        $ids = fn ($q) => array_column($this->getJson('/inventory/compras/datos?' . $q)->assertOk()->json('filas'), 'id');
        $this->assertContains($f, $ids('con_pendiente=1&q=' . urlencode(DB::table('supplier_invoices')->where('id', $f)->value('invoice_number'))));
        $this->assertNotContains($f, $ids('con_saldo=1&proveedor_id=' . DB::table('supplier_invoices')->where('id', $f)->value('supplier_id')));
        $this->abonar($f, 1)->assertOk();
        $this->assertContains($f, $ids('con_saldo=1&proveedor_id=' . DB::table('supplier_invoices')->where('id', $f)->value('supplier_id')));
        $prov = collect($this->getJson('/inventory/compras/datos?vista=proveedores')->assertOk()->json('filas'))
            ->firstWhere('proveedor_id', (int) DB::table('supplier_invoices')->where('id', $f)->value('supplier_id'));
        $this->assertSame('-1.00', $prov['saldo']);
    }

    public function test_cerrar_pendiente_y_redondeo_de_centavos(): void
    {
        $this->claves();
        $u = $this->usuario();
        $al = $this->almacen();
        [$f, [$r]] = $this->compra($u, [[3, 0.33]]);
        $this->recibir($f, $al, [[$r, 3, '0.335']])->assertOk();
        $d = $this->getJson("/inventory/compras/$f/datos")->assertOk()->json();
        // El precio de recepción se guarda con dos decimales (0.34): 3 × 0.34 = 1.02.
        $this->assertSame('1.02', $d['compra']['valor_recibido']);

        [$g, [$s]] = $this->compra($u, [[5, 1]]);
        $this->recibir($g, $al, [[$s, 2]])->assertOk();
        $this->postJson("/inventory/compras/$g/renglon/$s/cerrar-pendiente", ['motivo' => 'El proveedor ya no lo surte'])->assertOk();
        $d = $this->getJson("/inventory/compras/$g/datos")->assertOk()->json();
        $this->assertEquals(0, $d['material'][0]['pendiente']);
        $this->assertNotNull($d['material'][0]['cerrado']);

        $this->assertSame(101, CompraSaldoService::centavos('1.005'));
        $this->assertSame(-101, CompraSaldoService::centavos('-1.005'));
        $this->assertSame('13600.00', CompraSaldoService::dinero('13600.0000'));
    }

    public function test_pantallas_se_dibujan_y_compras_redirige_con_la_clave(): void
    {
        $this->claves();
        $u = $this->usuario(array_merge(self::PERMISOS, ['inventory_supplier_invoice_add_supplier_invoice']));
        [$f] = $this->compra($u, [[2, 10]]);
        $this->get('/inventory/compras')->assertOk()->assertSee('Nueva compra')->assertSee('Saldos por proveedor')->assertSee('Con material pendiente');
        $this->get("/inventory/compras/$f")->assertOk()->assertSee('Ver proveedor en el mapa')->assertSee('fa-map-marker-alt', false);
        $this->get('/inventory/supplier-invoice')->assertRedirect('/inventory/compras');
    }
}
