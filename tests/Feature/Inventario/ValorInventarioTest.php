<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\CostoUnitarioService;
use App\Modules\Addons\Inventario\Services\ValorInventarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** #2493 — valor y merma en pesos. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class ValorInventarioTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(): User
    {
        $u = new User();
        $l = 'val_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function articulo(string $n): InventoryItem
    {
        $t = InventoryItemType::firstOrCreate(['name' => 'Tipo material'], ['type' => 'material', 'description' => 'x']);

        return InventoryItem::create(['name' => $n, 'inventory_item_type_id' => $t->id, 'middle_limit' => 1, 'high_limit' => 100, 'unidad' => 'pieza']);
    }

    private function existencia(InventoryItem $i, string $tipo, int $id, float $cantidad): void
    {
        InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_type' => $tipo, 'modelable_id' => $id, 'current_stock' => $cantidad]);
    }

    public function test_valor_usa_costo_vigente_y_sin_costo_no_se_valua(): void
    {
        // BaseModel firma created_by con el usuario en sesión y la base limpia tiene llaves foráneas a users.
        $autor = $this->usuario();
        $this->actingAs($autor);
        $tecnico = $this->usuario();
        $alm = InventoryStore::create(['name' => 'Alm valor', 'description' => 'x']);
        $conCosto = $this->articulo('Conector valor');
        $sinCosto = $this->articulo('Pinza valor');
        $this->existencia($conCosto, InventoryStore::class, $alm->id, 10);
        $this->existencia($sinCosto, InventoryStore::class, $alm->id, 3);
        $this->existencia($conCosto, User::class, $tecnico->id, 2);

        $c = new CostoUnitarioService;
        $c->registrar($conCosto->id, 3, 'pieza', '2020-01-01', null, null);
        $c->registrar($conCosto->id, 4, 'pieza', '2021-01-01', null, null); // el vigente hoy

        $r = (new ValorInventarioService($c))->valor();
        $almacen = collect($r['almacenes'])->firstWhere('id', $alm->id);
        $this->assertSame(40.0, (float) $almacen['valor']);
        $this->assertSame(2, $almacen['articulos']);
        $this->assertSame(1, $almacen['sin_costo']);
        $this->assertSame('Alm valor', $almacen['nombre']);
        $tec = collect($r['tecnicos'])->firstWhere('id', $tecnico->id);
        $this->assertSame(8.0, (float) $tec['valor']);
        $this->assertSame(0, $tec['sin_costo']);
        $this->assertIsArray((new ValorInventarioService($c))->merma('2020-01-01', '2020-01-02'));
    }

    public function test_ruta_valor_exige_clave_y_permiso(): void
    {
        $permiso = Permission::firstOrCreate(['name' => 'inventario.ver_costos', 'guard_name' => 'web']);
        $con = $this->usuario();
        $con->givePermissionTo($permiso);
        $sin = $this->usuario();

        config(['inventario.costos_habilitado' => false]);
        $this->actingAs($con)->getJson('/inventory/merma_tecnico/valor')->assertStatus(404);

        config(['inventario.costos_habilitado' => true]);
        $this->actingAs($con)->getJson('/inventory/merma_tecnico/valor')->assertOk()->assertJsonStructure(['almacenes', 'tecnicos', 'merma']);
        $this->actingAs($sin)->getJson('/inventory/merma_tecnico/valor')->assertStatus(403);
    }
}
