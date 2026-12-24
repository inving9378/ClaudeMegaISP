<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\User;
use App\Modules\Addons\Inventario\Models\InventoryItemCaracteristica;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * Seguimiento de #2528: la lista de Características del artículo (E4, #2540) hace las mismas consultas con 1 que
 * con 30 renglones. Datos inventados; correr SOLO por nombre de archivo contra megaisp_test.
 */
class CaracteristicasConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function consultasDeLista(int $itemId): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->getJson("/inventory/articulo/{$itemId}/caracteristicas");
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        $r->assertOk();

        return [$r->json(), $n];
    }

    public function test_lista_de_caracteristicas_no_crece_en_consultas_con_los_renglones(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        config(['inventario.ficha_articulo_completa' => true, 'inventario.caracteristicas_articulo' => true, 'inventario.candado_por_nivel' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = new User();
        $l = 'cq_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'inventory_item_view_inventory_item', 'guard_name' => 'web']));
        $this->actingAs($u);

        $t = InventoryItemType::create(['name' => 'Tipo cq ' . Str::random(5), 'type' => 'tool', 'description' => 'x']);
        $uno = InventoryItem::create(['name' => 'Art cq 1', 'inventory_item_type_id' => $t->id, 'middle_limit' => 1, 'high_limit' => 10, 'unidad' => 'pieza']);
        $muchos = InventoryItem::create(['name' => 'Art cq 30', 'inventory_item_type_id' => $t->id, 'middle_limit' => 1, 'high_limit' => 10, 'unidad' => 'pieza']);
        InventoryItemCaracteristica::create(['inventory_item_id' => $uno->id, 'clave' => 'Color', 'valor' => 'negro', 'orden' => 1]);
        for ($i = 1; $i <= 30; $i++) {
            InventoryItemCaracteristica::create(['inventory_item_id' => $muchos->id, 'clave' => "Clave $i", 'valor' => "v$i", 'orden' => $i]);
        }

        $this->consultasDeLista($uno->id); // calienta cachés
        [$una, $qUna] = $this->consultasDeLista($uno->id);
        [$todas, $qTodas] = $this->consultasDeLista($muchos->id);

        $this->assertCount(1, $una);
        $this->assertCount(30, $todas);
        $this->assertSame('Clave 1', $todas[0]['clave']);
        $this->assertSame('Clave 30', $todas[29]['clave']);
        $this->assertSame($qUna, $qTodas, "Las consultas crecieron con los renglones: $qUna → $qTodas");
    }
}
