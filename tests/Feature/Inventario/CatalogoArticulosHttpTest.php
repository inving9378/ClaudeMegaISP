<?php

namespace Tests\Feature\Inventario;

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
 * #2527: GET /inventory/inventory_item_stock/catalogo respondía 500 porque la lista de tipos se pide sin la columna
 * `type` y el accessor type_name tronaba. Se prueba la ruta real (JSON serializado) con un administrador y con
 * Mostrador. Datos sintéticos; correr SOLO por nombre de archivo (megaisp_test).
 */
class CatalogoArticulosHttpTest extends TestCase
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

    public function test_el_catalogo_responde_200_con_articulos_para_administrador_y_mostrador(): void
    {
        $creador = $this->usuario();
        // Un tipo con clase y otro sin ella (null): la lista de tipos de la página 1 no debe tronar por ninguno.
        $conClase = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético A', 'type' => 'material', 'created_by' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
        $sinClase = DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo sintético B', 'created_by' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
        $almacen = DB::table('inventory_stores')->insertGetId(['name' => 'Almacén sintético ' . Str::random(4), 'user_id' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
        $sufijo = Str::lower(Str::random(6));
        foreach ([$conClase, $sinClase] as $n => $tipo) {
            $item = DB::table('inventory_items')->insertGetId(['name' => "Artículo $sufijo $n", 'inventory_item_type_id' => $tipo, 'created_by' => $creador->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory_item_stocks')->insert(['inventory_item_id' => $item, 'modelable_type' => InventoryStore::class, 'modelable_id' => $almacen, 'current_stock' => 5, 'created_at' => now(), 'updated_at' => now()]);
        }

        $admin = $this->usuario('super-administrator');
        $mostrador = $this->usuario('Mostrador', ['inventory_store_view_inventory_store', 'inventory_item_view_inventory_item']);

        foreach (['administrador' => $admin, 'Mostrador' => $mostrador] as $quien => $u) {
            // Página 1 sin filtros: es la que trae la lista de tipos y la que daba 500.
            $r = $this->actingAs($u)->getJson('/inventory/inventory_item_stock/catalogo?page=1');
            $r->assertOk();
            $this->assertGreaterThan(0, $r->json('total'), "$quien ve artículos");
            $this->assertNotEmpty($r->json('data'), "$quien recibe tarjetas");
            $this->assertNotEmpty($r->json('tipos'), "$quien recibe la lista de tipos");

            $b = $this->actingAs($u)->getJson('/inventory/inventory_item_stock/catalogo?page=1&q=' . $sufijo);
            $b->assertOk();
            $this->assertSame(2, $b->json('total'), "$quien encuentra los dos artículos sintéticos");
        }
    }
}
