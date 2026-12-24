<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2920: guarda contra un N+1 futuro en las rutas reales POST inventory_item_stock/table (Existencias por almacén)
 * y POST inventory_movement/table (Movimientos). #2528 ya cubre el helper; aquí se pasa por la ruta completa
 * (middleware, controlador, consulta paginada) y se exige que las consultas no crezcan entre 1 y 30 renglones.
 * Datos propios; correr SOLO por nombre de archivo (megaisp_test).
 */
class TablasInventarioEndpointConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private string $sufijo;

    private function admin(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function sembrar(int $n, User $duenio): void
    {
        $alm = InventoryStore::create(['name' => 'Alm ' . $this->sufijo, 'description' => 'x']);
        $zona = DB::table('store_zones')->insertGetId(['name' => 'Zona ' . $this->sufijo, 'description' => 'x', 'store_id' => $alm->id, 'created_at' => now(), 'updated_at' => now()]);
        $tipo = InventoryItemType::firstOrCreate(['name' => 'Tipo prueba 2920'], ['type' => 'material', 'description' => 'x']);
        for ($i = 0; $i < $n; $i++) {
            $item = InventoryItem::create(['name' => "Art {$this->sufijo} $i", 'inventory_item_type_id' => $tipo->id, 'middle_limit' => 2, 'high_limit' => 10]);
            $stock = InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_type' => InventoryStore::class, 'modelable_id' => $alm->id, 'current_stock' => 5]);
            $movId = DB::table('inventory_movements')->insertGetId([
                'inventory_item_id' => $item->id, 'created_by' => $duenio->id, 'type' => 'Entrada', 'quantity' => 5,
                'description' => "Mov {$this->sufijo}", 'status' => 'accepted',
                'movementable_from_type' => User::class, 'movementable_from_id' => $duenio->id,
                'movementable_to_type' => InventoryStore::class, 'movementable_to_id' => $alm->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('inventory_item_store_zones')->insert(['inventory_item_id' => $item->id, 'store_zone_id' => $zona, 'inventory_store_id' => $alm->id, 'quantity' => '5', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory_reservations')->insert(['inventory_item_id' => $item->id, 'movement_id' => $movId, 'modelable_type' => InventoryStore::class, 'modelable_id' => $alm->id, 'quantity' => 2, 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory_item_media')->insert(['inventory_item_stock_id' => $stock->id, 'inventory_item_id' => $item->id, 'url' => "fotos/{$this->sufijo}/a.jpg", 'name' => 'a.jpg', 'type' => 'image', 'size' => 1, 'order' => 1, 'created_by' => $duenio->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** POST a la ruta real; devuelve [filas, consultas]. */
    private function pedir(User $u, string $ruta, string $modulo, int $limite, string $buscar): array
    {
        $cols = Module::where('name', $modulo)->first()->columnsDatatable->pluck('name')->unique()->values();
        $payload = [
            'data' => ['columns' => $cols->map(fn ($c) => ['data' => $c])->all()],
            'draw' => 1, 'limits' => $limite, 'start' => 0, 'search' => ['value' => $buscar],
            'modal' => ['modal' => 'm'],
        ];
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->actingAs($u)->postJson($ruta, $payload);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();
        $r->assertOk();

        return [$r->json('data') ?? [], $consultas];
    }

    public function test_existencias_y_movimientos_no_crecen_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->sufijo = Str::lower(Str::random(5));
        $duenio = $this->admin();
        $this->actingAs($duenio);
        $this->sembrar(30, $duenio);
        $u = $this->admin();

        foreach ([
            ['/inventory/inventory_item_stock/table', 'InventoryItemStock', 'Alm ' . $this->sufijo],
            ['/inventory/inventory_movement/table', 'InventoryMovement', 'Mov ' . $this->sufijo],
        ] as [$ruta, $modulo, $buscar]) {
            $this->pedir($u, $ruta, $modulo, 1, $buscar); // calienta permisos y cachés
            [$una, $q1] = $this->pedir($u, $ruta, $modulo, 1, $buscar);
            [$treinta, $q30] = $this->pedir($u, $ruta, $modulo, 30, $buscar);

            $this->assertCount(1, $una, "$ruta: con limits=1 debe traer 1 renglón");
            $this->assertCount(30, $treinta, "$ruta: con limits=30 debe traer 30 renglones (datos propios)");
            $this->assertSame($q1, $q30, "$ruta: $q1 consultas con 1 renglón y $q30 con 30");
        }
    }
}
