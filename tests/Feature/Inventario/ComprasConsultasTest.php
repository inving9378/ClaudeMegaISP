<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\CreatesApplication;

/**
 * #2926 (E6 de #2516, fase 1 de #2922): las pantallas de Compras con «pagado» y «recogido» por renglón no deben hacer
 * consultas por renglón. Se mide el número de consultas con una compra de 1 renglón y con otra de 30: debe ser igual.
 * Datos genéricos, propios de la prueba. Mismo patrón que TablasInventarioConsultasTest (#2528).
 */
class ComprasConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $u = new User();
        $l = 'cco_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        foreach (['inventory_supplier_view_supplier', 'inventory_supplier_edit_supplier', 'inventory_supplier_invoice_view_supplier_invoice',
            'inventory_supplier_invoice_edit_supplier_invoice', 'inventory_supplier_invoice_cancelar_movimiento', 'inventory_store_view_all'] as $p) {
            $u->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        return $u;
    }

    /** Encendidas solo dentro de la prueba (el .env del 80 lo leen las pruebas, así que se fijan aquí). */
    private function claves(): void
    {
        config([
            'inventario.proveedor_ficha_habilitado' => true,
            'inventario.compras_seguimiento_habilitado' => true,
            'inventario.compras_saldos_habilitado' => true,
            'inventario.candado_por_nivel' => false,
        ]);
    }

    /** Proveedor con una compra de $n renglones, todos pagados y con recogido parcial. @return array{0:int,1:int} proveedor, compra */
    private function compra(User $u, int $n): array
    {
        $pid = DB::table('suppliers')->insertGetId(['name' => 'Proveedor genérico ' . Str::random(4), 'status' => 'active',
            'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo consultas compras'], ['type' => 'material', 'description' => 'x']);
        $f = DB::table('supplier_invoices')->insertGetId(['supplier_id' => $pid, 'invoice_number' => 'F-' . Str::random(5),
            'date' => '2026-01-05', 'total' => $n * 50, 'status' => 'pending', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < $n; $i++) {
            $art = InventoryItem::create(['name' => 'Artículo consultas ' . $i . Str::random(3), 'inventory_item_type_id' => $t->id, 'unidad' => 'pieza']);
            DB::table('supplier_invoice_items')->insert(['supplier_invoice_id' => $f, 'inventory_item_id' => $art->id,
                'quantity' => 10, 'store_price' => 5, 'total' => 50, 'pagado' => true, 'pagado_fecha' => '2026-01-06',
                'recogido_cantidad' => 3, 'recogido_fecha' => '2026-01-07', 'created_at' => now(), 'updated_at' => now()]);
        }

        return [$pid, $f];
    }

    /** Hace la petición y devuelve [json, consultas]. */
    private function medir(string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $json = $this->getJson($url)->assertOk()->json();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$json, $consultas];
    }

    public function test_consultas_de_compras_no_crecen_con_los_renglones(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->claves();
        $this->actingAs($u = $this->usuario());
        [$pUno, $fUno] = $this->compra($u, 1);
        [$pMuchos, $fMuchos] = $this->compra($u, 30);

        $this->medir("/inventory/proveedores/ficha/$pUno/por_recoger"); // calienta cachés (permisos, rutas)

        // Pestaña «Por recoger» del proveedor: pagado y recogido por renglón.
        [$uno, $qUno] = $this->medir("/inventory/proveedores/ficha/$pUno/por_recoger");
        [$muchos, $qMuchos] = $this->medir("/inventory/proveedores/ficha/$pMuchos/por_recoger");
        $this->assertCount(1, $uno['compras'][0]['renglones']);
        $this->assertCount(30, $muchos['compras'][0]['renglones']);
        $this->assertTrue($muchos['compras'][0]['renglones'][0]['pagado']);
        $this->assertEquals(3, $muchos['compras'][0]['renglones'][0]['recogido']);
        $this->assertSame($qUno, $qMuchos, "Por recoger: $qUno consultas con 1 renglón y $qMuchos con 30");

        // Lista de Compras (filtrada por proveedor, una sola compra con 1 o con 30 renglones).
        [$lUno, $qlUno] = $this->medir("/inventory/compras/datos?proveedor_id=$pUno");
        [$lMuchos, $qlMuchos] = $this->medir("/inventory/compras/datos?proveedor_id=$pMuchos");
        $this->assertCount(1, $lUno['filas']);
        $this->assertCount(1, $lMuchos['filas']);
        $this->assertSame($qlUno, $qlMuchos, "Lista de Compras: $qlUno consultas con 1 renglón y $qlMuchos con 30");

        // Detalle de la compra: material por renglón. La primera petición a este endpoint calienta cachés propias
        // (11 consultas contra 9 después), así que se calienta antes de medir y se exige que no CREZCA (<=).
        $this->medir("/inventory/compras/$fUno/datos");
        [$dUno, $qdUno] = $this->medir("/inventory/compras/$fUno/datos");
        [$dMuchos, $qdMuchos] = $this->medir("/inventory/compras/$fMuchos/datos");
        $this->assertCount(1, $dUno['material']);
        $this->assertCount(30, $dMuchos['material']);
        $this->assertLessThanOrEqual($qdUno, $qdMuchos, "Detalle de compra: $qdUno consultas con 1 renglón y $qdMuchos con 30");
    }
}
