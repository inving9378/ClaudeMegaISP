<?php

namespace Tests\Feature;

use App\Http\HelpersModule\module\inventory\inventoryitemstock\InventoryItemStockDatatableHelper;
use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 2-dic-2026 (Irving): Mostrador tenía los permisos de inventario y no veía las existencias, y la supervisora de
 * mostrador no tenía lo de Mostrador. Datos sintéticos; correr SOLO por nombre (megaisp_test).
 */
class PermisosMostradorInventarioTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private function usuario(?string $rol = null, array $permisos = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $rol && $u->assignRole(Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']));
        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $u->givePermissionTo($p);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    public function test_quien_ve_almacenes_ve_todas_las_existencias_y_el_tecnico_solo_las_suyas(): void
    {
        $creador = $this->usuario();
        $tecnico = $this->usuario('TECNICO');
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético', 'created_by' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
        $item = DB::table('inventory_items')->insertGetId(['name' => 'Artículo sintético', 'inventory_item_type_id' => $tipo, 'created_by' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
        $almacen = DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sintético ' . Str::random(4), 'user_id' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
        $enAlmacen = DB::table('inventory_item_stocks')->insertGetId(['inventory_item_id' => $item, 'modelable_type' => InventoryStore::class, 'modelable_id' => $almacen, 'current_stock' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $delTecnico = DB::table('inventory_item_stocks')->insertGetId(['inventory_item_id' => $item, 'modelable_type' => User::class, 'modelable_id' => $tecnico->id, 'current_stock' => 2, 'created_at' => now(), 'updated_at' => now()]);

        $ve = function (User $u) {
            $this->actingAs($u);
            $h = app(InventoryItemStockDatatableHelper::class);
            $ids = $h->ordering_query(0, 1000, 'id', 'desc')->pluck('id')->all();

            return [$h->count(), $ids];
        };

        [$total, $ids] = $ve($this->usuario('Mostrador', ['inventory_store_view_inventory_store']));
        $this->assertContains($enAlmacen, $ids);
        $this->assertContains($delTecnico, $ids);
        $this->assertSame(count($ids), min($total, 1000), 'el conteo cuadra con las filas');

        // Con los filtros de la pantalla (vacíos), igual: el filtro del modelo tenía su propia restricción.
        $this->actingAs($this->usuario('Mostrador', ['inventory_store_view_inventory_store']));
        $this->assertGreaterThanOrEqual(2, app(InventoryItemStockDatatableHelper::class)->count(['inventory_item_type_id' => [], 'user_id' => [], 'inventory_store_id' => []]));
        $this->assertGreaterThanOrEqual(1, app(\App\Http\HelpersModule\module\inventory\inventorystore\InventoryStoreDatatableHelper::class)->count(), 've los almacenes aunque no sea responsable');

        [$totalTec, $idsTec] = $ve($tecnico);
        $this->assertSame([$delTecnico], array_values(array_intersect($idsTec, [$enAlmacen, $delTecnico])));
        $this->assertSame(count($idsTec), $totalTec, 'al técnico el conteo y las filas coinciden');
    }

    public function test_la_supervisora_de_mostrador_recibe_todo_lo_de_mostrador_sin_perder_lo_suyo(): void
    {
        $mostrador = Role::firstOrCreate(['name' => 'Mostrador', 'guard_name' => 'web']);
        $supervisor = Role::firstOrCreate(['name' => 'SUPERVISOR_MOSTRADOR', 'guard_name' => 'web']);
        foreach (['sint_mostrador_' . Str::random(5), 'sint_mostrador_' . Str::random(5)] as $p) {
            $mostrador->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $propio = Permission::firstOrCreate(['name' => 'sint_supervisor_' . Str::random(5), 'guard_name' => 'web']);
        $supervisor->givePermissionTo($propio);

        (require base_path('database/migrations/2026_12_02_090000_supervisor_mostrador_con_los_permisos_de_mostrador.php'))->up();

        $supervisor = $supervisor->fresh();
        $this->assertSame([], $mostrador->fresh()->permissions->pluck('name')->diff($supervisor->permissions->pluck('name'))->values()->all());
        $this->assertTrue($supervisor->hasPermissionTo($propio->name), 'no pierde lo que ya tenía');
    }
}
