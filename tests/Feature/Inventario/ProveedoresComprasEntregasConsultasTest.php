<?php

namespace Tests\Feature\Inventario;

use App\Http\HelpersModule\module\inventory\supplier\SupplierDatatableHelper;
use App\Http\HelpersModule\module\inventory\supplierinvoice\SupplierInvoiceDatatableHelper;
use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\Module;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\CompraSaldoService;
use App\Modules\Addons\Inventario\Services\EntregaMaterialService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #2909: Proveedores, Facturas de proveedor, Compras (lista y saldos) y Entregas no deben hacer consultas por fila
 * (mismo patrón que #2528/#2898). Datos inventados; correr SOLO por nombre de archivo (megaisp_test).
 */
class ProveedoresComprasEntregasConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private string $sufijo;

    private function usuario(): User
    {
        $u = new User();
        $l = 'pce_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    /** Cuenta las consultas de $fn (que debe cargar Y transformar las filas). */
    private function contar(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $fn();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $n];
    }

    /** Tabla de datatable por la ruta real: consulta del helper + transform. */
    private function tabla(string $helperClass, string $modulo, string $busca, int $limite): array
    {
        $cols = Module::where('name', $modulo)->first()->columnsDatatable->pluck('name')->unique()->values();
        $req = Request::create('/x', 'POST', ['data' => ['columns' => $cols->map(fn ($c) => ['data' => $c])->all()], 'draw' => 1, 'modal' => ['modal' => 'm']]);
        $helper = app($helperClass);

        return $this->contar(function () use ($helper, $req, $busca, $limite) {
            $filas = $helper->searching_query(0, $limite, 'id', 'asc', $busca, null);

            return $helper->transform(collect(['array' => $filas, 'totalData' => count($filas), 'totalFiltered' => count($filas), 'request' => $req]))['data'];
        });
    }

    private function proveedores(int $n): array
    {
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $p = Supplier::create(['name' => "Prov {$this->sufijo} $i", 'status' => 'active']);
            DB::table('supplier_vendors')->insert([
                ['supplier_id' => $p->id, 'name' => 'V1', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
                ['supplier_id' => $p->id, 'name' => 'V2', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ]);
            $ids[] = $p->id;
        }

        return $ids;
    }

    private function facturas(array $provIds): array
    {
        $tipo = InventoryItemType::firstOrCreate(['name' => 'Tipo prueba 2909'], ['type' => 'material', 'description' => 'x']);
        $item = InventoryItem::create(['name' => "Art {$this->sufijo}", 'inventory_item_type_id' => $tipo->id]);
        $ids = [];
        foreach ($provIds as $i => $pid) {
            $vend = DB::table('supplier_vendors')->where('supplier_id', $pid)->value('id');
            $f = SupplierInvoice::create(['supplier_id' => $pid, 'supplier_vendor_id' => $vend, 'invoice_number' => "FP-{$this->sufijo}-$i",
                'date' => now()->toDateString(), 'total' => 100 + $i, 'status' => 'pending']);
            DB::table('supplier_invoice_items')->insert(['supplier_invoice_id' => $f->id, 'inventory_item_id' => $item->id,
                'quantity' => 4, 'store_price' => 25, 'total' => 100, 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = $f->id;
        }

        return $ids;
    }

    public function test_tabla_de_proveedores_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->sufijo = Str::lower(Str::random(5));
        $this->actingAs($this->usuario());
        $this->proveedores(30);

        $this->tabla(SupplierDatatableHelper::class, 'Supplier', $this->sufijo, 1); // calienta cachés
        [, $qUna] = $this->tabla(SupplierDatatableHelper::class, 'Supplier', $this->sufijo, 1);
        [$filas, $qTreinta] = $this->tabla(SupplierDatatableHelper::class, 'Supplier', $this->sufijo, 30);

        $this->assertCount(30, $filas);
        $this->assertSame($qUna, $qTreinta, "Proveedores: las consultas crecen con las filas ($qUna vs $qTreinta)");
    }

    public function test_tabla_de_facturas_de_proveedor_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->sufijo = Str::lower(Str::random(5));
        $this->actingAs($this->usuario());
        $this->facturas($this->proveedores(30));

        $this->tabla(SupplierInvoiceDatatableHelper::class, 'SupplierInvoice', $this->sufijo, 1);
        [, $qUna] = $this->tabla(SupplierInvoiceDatatableHelper::class, 'SupplierInvoice', $this->sufijo, 1);
        [$filas, $qTreinta] = $this->tabla(SupplierInvoiceDatatableHelper::class, 'SupplierInvoice', $this->sufijo, 30);

        $this->assertCount(30, $filas);
        $this->assertSame($qUna, $qTreinta, "Facturas de proveedor: las consultas crecen con las filas ($qUna vs $qTreinta)");
    }

    public function test_compras_lista_y_saldos_por_proveedor_no_crecen_en_consultas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->sufijo = Str::lower(Str::random(5));
        $this->actingAs($this->usuario());
        $provs = $this->proveedores(30);
        $this->facturas($provs);
        $svc = app(CompraSaldoService::class);

        // Lista: una compra (por proveedor) contra las 30 (por texto de búsqueda).
        $svc->lista(['q' => "FP-{$this->sufijo}-0"]);
        [$una, $qUna] = $this->contar(fn () => $svc->lista(['proveedor_id' => $provs[0]]));
        [$treinta, $qTreinta] = $this->contar(fn () => $svc->lista(['q' => "FP-{$this->sufijo}-"]));
        $this->assertCount(1, $una['filas']);
        $this->assertSame(30, $treinta['total']);
        $this->assertCount(min(30, CompraSaldoService::POR_PAGINA), $treinta['filas']);
        $this->assertSame($qUna, $qTreinta, "Compras (lista): las consultas crecen con las filas ($qUna vs $qTreinta)");

        // Saldos por proveedor: una consulta agregada sin importar cuántos proveedores.
        [$saldos, $qSaldos] = $this->contar(fn () => $svc->saldosPorProveedor());
        $propios = collect($saldos)->filter(fn ($s) => in_array($s['proveedor_id'], $provs, true));
        $this->assertCount(30, $propios);
        $this->assertLessThanOrEqual(2, $qSaldos, "Saldos por proveedor hizo $qSaldos consultas");
    }

    private function entregas(int $n, string $marca): array
    {
        $autor = $this->usuario();
        $tec = $this->usuario();
        $alm = InventoryStore::create(['name' => "Alm {$this->sufijo}$marca", 'description' => 'x']);
        $tipo = InventoryItemType::firstOrCreate(['name' => 'Tipo prueba 2909'], ['type' => 'material', 'description' => 'x']);
        $item = InventoryItem::create(['name' => "Art ent {$this->sufijo}", 'inventory_item_type_id' => $tipo->id]);
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $id = DB::table('inventario_entregas')->insertGetId(['folio' => "EN-{$this->sufijo}{$marca}-$i", 'tipo' => 'ENT', 'inventory_store_id' => $alm->id,
                'tecnico_user_id' => $tec->id, 'entregado_por_user_id' => $autor->id, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now()]);
            foreach ([2, 3] as $c) {
                DB::table('inventario_entrega_lineas')->insert(['entrega_id' => $id, 'inventory_item_id' => $item->id, 'cantidad' => $c, 'created_at' => now(), 'updated_at' => now()]);
            }
            $ids[] = $id;
        }

        return [$tec, $ids];
    }

    public function test_lista_de_entregas_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->sufijo = Str::lower(Str::random(5));
        $this->actingAs($this->usuario());
        [$tec1] = $this->entregas(1, 'a');
        [$tec30, $ids30] = $this->entregas(30, 'b');
        $svc = app(EntregaMaterialService::class);

        $svc->lista($tec1->id); // calienta cachés
        [$una, $qUna] = $this->contar(fn () => $svc->lista($tec1->id));
        [$treinta, $qTreinta] = $this->contar(fn () => $svc->lista($tec30->id));

        $this->assertCount(1, $una);
        $this->assertCount(30, $treinta);
        $this->assertSame($qUna, $qTreinta, "Entregas: las consultas crecen con las filas ($qUna vs $qTreinta)");
        $this->assertCount(2, $treinta[0]['lineas']);
        $this->assertSame("Alm {$this->sufijo}b", $treinta[0]['almacen']);
        $this->assertNotSame('', $treinta[0]['entrega']);
        $this->assertNotSame('', $treinta[0]['tecnico']);
    }
}
