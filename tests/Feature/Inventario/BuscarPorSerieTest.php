<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/** #3750: buscar artículos por número de serie (parcial, mínimo 3 caracteres). Datos sintéticos; correr por nombre de archivo. */
class BuscarPorSerieTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    public function test_encuentra_por_serie_exacta_y_parcial_en_listado_y_catalogo(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::find($id);
        $u->assignRole(Role::firstOrCreate(['name' => 'super-administrator', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $u = $u->fresh();
        $this->actingAs($u);

        if (! DB::table('modules')->where('name', 'InventoryItemStock')->exists()) {
            DB::table('modules')->insert(['name' => 'InventoryItemStock', 'is_main' => 1, 'group' => 'Administration', 'created_at' => now(), 'updated_at' => now()]);
        }

        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sint', 'type' => 'material', 'created_by' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $almacen = DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sint ' . Str::random(4), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $serie = 'SN' . strtoupper(Str::random(8));
        $item = DB::table('inventory_items')->insertGetId(['name' => 'Equipo ' . Str::random(6), 'serial_number' => $serie, 'inventory_item_type_id' => $tipo, 'created_by' => $id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inventory_item_stocks')->insert(['inventory_item_id' => $item, 'modelable_type' => InventoryStore::class, 'modelable_id' => $almacen, 'current_stock' => 1, 'created_at' => now(), 'updated_at' => now()]);

        foreach ([$serie, substr($serie, 3, 5)] as $q) {
            // columnas sin serial_number: igual debe buscarla
            $n = InventoryItemStock::filters(['inventory_item_name'], $q)->where('inventory_item_id', $item)->count();
            $this->assertSame(1, $n, "listado por '$q'");
            $r = (new \App\Services\Inventario\CatalogoArticulosService())->listar($u, ['q' => $q, 'page' => 1]);
            $this->assertSame(1, $r['total'], "catálogo por '$q'");
        }

        // mínimo 3 caracteres: dos no buscan serie
        $this->assertSame(0, InventoryItemStock::filters(['inventory_item_name'], substr($serie, 0, 2))->where('inventory_item_id', $item)->count());
        // otro almacén/no coincidente
        $this->assertSame(0, InventoryItemStock::filters(['inventory_item_name'], 'ZZZ' . Str::random(6))->where('inventory_item_id', $item)->count());
    }
}
