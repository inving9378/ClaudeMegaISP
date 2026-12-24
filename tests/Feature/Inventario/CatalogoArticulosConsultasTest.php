<?php

namespace Tests\Feature\Inventario;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #2897 (patrón #2528): el Catálogo de artículos (páginas 1 y 2) no debe hacer más consultas por tener más
 * tarjetas. Datos sintéticos; se cuenta con 1, 30 y 50 artículos (24 por página) y se exige el mismo número.
 * Correr SOLO por nombre de archivo contra megaisp_test.
 */
class CatalogoArticulosConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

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

    /** Crea $n artículos con existencia en un almacén, reserva y dos fotos; devuelve el sufijo para filtrar con q. */
    private function sembrar(int $n, int $creador): string
    {
        $s = Str::lower(Str::random(8));
        $tipo = DB::table('inventory_item_types')->insertGetId(['name' => "Tipo $s", 'type' => 'material', 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
        $alm = DB::table('inventory_stores')->insertGetId(['name' => "Alm $s", 'user_id' => $creador, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < $n; $i++) {
            $item = DB::table('inventory_items')->insertGetId(['name' => sprintf('Art %s %03d', $s, $i), 'inventory_item_type_id' => $tipo, 'middle_limit' => 2, 'high_limit' => 10, 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
            $stock = DB::table('inventory_item_stocks')->insertGetId(['inventory_item_id' => $item, 'modelable_type' => \App\Models\InventoryStore::class, 'modelable_id' => $alm, 'current_stock' => 5, 'created_at' => now(), 'updated_at' => now()]);
            foreach ([2, 1] as $orden) {
                DB::table('inventory_item_media')->insert(['inventory_item_stock_id' => $stock, 'inventory_item_id' => $item, 'url' => "fotos/$s/$orden.jpg", 'name' => "$orden.jpg", 'type' => 'image', 'size' => 1, 'order' => $orden, 'created_by' => $creador, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return $s;
    }

    /** @return array{0:int,1:int} [consultas, tarjetas] */
    private function medir(User $u, string $sufijo, int $pagina): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $this->actingAs($u)->getJson("/inventory/inventory_item_stock/catalogo?page=$pagina&q=$sufijo");
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();
        $r->assertOk();

        return [$n, count($r->json('data'))];
    }

    public function test_paginas_1_y_2_del_catalogo_no_crecen_con_las_tarjetas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $u = $this->admin();
        $uno = $this->sembrar(1, $u->id);
        $treinta = $this->sembrar(30, $u->id);
        $cincuenta = $this->sembrar(50, $u->id);

        $this->medir($u, $uno, 1); // calienta cachés (permisos, columnas)

        [$q1, $t1] = $this->medir($u, $uno, 1);
        [$q24, $t24] = $this->medir($u, $treinta, 1);
        [$q24b, $t24b] = $this->medir($u, $cincuenta, 1);
        $this->assertSame([1, 24, 24], [$t1, $t24, $t24b]);
        $this->assertSame($q1, $q24, "Página 1: $q1 consultas con 1 tarjeta y $q24 con 24");
        $this->assertSame($q24, $q24b);

        [$p2a, $c2a] = $this->medir($u, $treinta, 2);
        [$p2b, $c2b] = $this->medir($u, $cincuenta, 2);
        $this->assertSame([6, 24], [$c2a, $c2b]);
        $this->assertSame($p2a, $p2b, "Página 2: $p2a consultas con 6 tarjetas y $p2b con 24");
    }
}
