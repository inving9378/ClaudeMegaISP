<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\ProveedorFichaService;
use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #2921 (E5 de #2915): la pestaña «Por recoger» del proveedor no debe consultar por compra ni por renglón.
 * Se mide ProveedorFichaService::porRecoger con 1 y con 30 compras (y con 1 y 30 renglones en una compra),
 * con el seguimiento (E6) apagado y encendido. Datos genéricos propios.
 */
class PorRecogerConsultasTest extends TestCase
{


    private function usuario(): User
    {
        $u = new User();
        $l = 'prc_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function proveedor(User $u): int
    {
        return DB::table('suppliers')->insertGetId(['name' => 'Proveedor genérico', 'status' => 'active', 'created_by' => $u->id,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** Siembra $compras compras pendientes con $renglones renglones cada una (la mitad con algo ya recogido). */
    private function sembrar(User $u, int $compras, int $renglones): int
    {
        $prov = $this->proveedor($u);
        $tipo = InventoryItemType::firstOrCreate(['name' => 'Tipo por recoger prueba'], ['type' => 'material', 'description' => 'x']);
        $arts = [];
        for ($a = 0; $a < $renglones; $a++) {
            $arts[] = InventoryItem::create(['name' => 'Art por recoger ' . Str::random(5), 'inventory_item_type_id' => $tipo->id, 'unidad' => 'pieza']);
        }
        for ($c = 0; $c < $compras; $c++) {
            $f = DB::table('supplier_invoices')->insertGetId(['supplier_id' => $prov, 'invoice_number' => 'F-' . Str::random(6),
                'date' => now()->subDays($c)->toDateString(), 'total' => 0, 'status' => $c % 2 ? 'dispatched' : 'pending',
                'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($arts as $k => $art) {
                $r = DB::table('supplier_invoice_items')->insertGetId(['supplier_invoice_id' => $f, 'inventory_item_id' => $art->id,
                    'quantity' => 10, 'store_price' => 0, 'total' => 0, 'created_at' => now(), 'updated_at' => now()]);
                if ($k % 2 === 0) {
                    DB::table('inventory_movements')->insert(['inventory_item_id' => $art->id, 'supplier_invoice_item_id' => $r,
                        'created_by' => $u->id, 'type' => 'Entrada', 'quantity' => 4, 'description' => 'x', 'status' => 'accepted',
                        'movementable_from_type' => User::class, 'movementable_from_id' => $u->id,
                        'movementable_to_type' => User::class, 'movementable_to_id' => $u->id,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        return $prov;
    }

    private function medir(int $proveedor, int $pagina = 1): array
    {
        $svc = app(ProveedorFichaService::class);
        $svc->porRecoger($proveedor, $pagina); // calienta cachés
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $svc->porRecoger($proveedor, $pagina);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $n];
    }

    /** @dataProvider seguimientos */
    public function test_consultas_no_crecen_con_las_compras(bool $seguimiento): void
    {
        config(['inventario.proveedor_ficha_habilitado' => true, 'inventario.compras_seguimiento_habilitado' => $seguimiento]);
        $u = $this->usuario();
        $this->actingAs($u);
        $una = $this->sembrar($u, 1, 2);
        $muchas = $this->sembrar($u, 30, 2);

        [$rUna, $qUna] = $this->medir($una);
        [$rMuchas, $qMuchas] = $this->medir($muchas);
        [$rP2, $qP2] = $this->medir($muchas, 2);

        $this->assertCount(1, $rUna['compras']);
        $this->assertSame(30, $rMuchas['total']);
        $this->assertCount(ProveedorFichaService::POR_PAGINA, $rMuchas['compras']);
        $this->assertCount(ProveedorFichaService::POR_PAGINA, $rP2['compras']);
        $this->assertSame($qUna, $qMuchas, "1 compra: $qUna consultas; 30 compras: $qMuchas");
        $this->assertSame($qUna, $qP2, "Página 2: $qP2 consultas");
    }

    /** @dataProvider seguimientos */
    public function test_consultas_no_crecen_con_los_renglones(bool $seguimiento): void
    {
        config(['inventario.proveedor_ficha_habilitado' => true, 'inventario.compras_seguimiento_habilitado' => $seguimiento]);
        $u = $this->usuario();
        $this->actingAs($u);
        $uno = $this->sembrar($u, 1, 1);
        $treinta = $this->sembrar($u, 1, 30);

        [$rUno, $qUno] = $this->medir($uno);
        [$rTreinta, $qTreinta] = $this->medir($treinta);

        $this->assertCount(1, $rUno['compras'][0]['renglones']);
        $this->assertCount(30, $rTreinta['compras'][0]['renglones']);
        $this->assertSame($qUno, $qTreinta, "1 renglón: $qUno consultas; 30 renglones: $qTreinta");
    }

    public static function seguimientos(): array
    {
        return ['seguimiento apagado' => [false], 'seguimiento encendido' => [true]];
    }
}
