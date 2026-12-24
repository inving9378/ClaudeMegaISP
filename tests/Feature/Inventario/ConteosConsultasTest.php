<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Controllers\Conteo\ConteoFisicoController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #2924 — Conteos (inventory/conteos/datos): las consultas no crecen entre 1 y 30 conteos. Correr SOLO por nombre de archivo (megaisp_test). */
class ConteosConsultasTest extends TestCase
{
    use DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $u = new User();
        $l = 'cnt_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    /** Crea $n conteos (la mitad de almacén, la mitad de técnico), cada uno con 3 renglones contados. */
    private function sembrar(int $n, User $u): void
    {
        $tipo = DB::table('inventory_item_types')->value('id') ?? DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo conteo 2924', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $items = collect(range(1, 3))->map(fn ($i) => InventoryItem::create(['name' => "Art 2924 $i", 'initial_stock' => 0, 'inventory_item_type_id' => $tipo])->id);
        for ($i = 0; $i < $n; $i++) {
            $almacen = $i % 2 === 0;
            $ent = $almacen ? InventoryStore::create(['name' => "Alm 2924 $i", 'description' => 'x'])->id : $this->usuario()->id;
            $cid = DB::table('inventory_counts')->insertGetId([
                'modelable_type' => $almacen ? InventoryStore::class : User::class, 'modelable_id' => $ent,
                'ciego' => false, 'status' => 'cerrado', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($items as $k => $iid) {
                DB::table('inventory_count_lines')->insert(['inventory_count_id' => $cid, 'inventory_item_id' => $iid,
                    'system_qty' => 10, 'counted_qty' => 10 - $k, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    private function datos(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(ConteoFisicoController::class)->datos(Request::create('/inventory/conteos/datos', 'GET'))->getData(true);
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r['conteos'], $q];
    }

    public function test_listado_de_conteos_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['inventario.conteos.activo' => true]);
        $u = $this->usuario();
        $this->actingAs($u);

        $this->sembrar(1, $u);
        $this->datos(); // calienta cachés
        [$una, $qUna] = $this->datos();

        $this->sembrar(29, $u);
        [$todas, $qTodas] = $this->datos();

        $this->assertGreaterThanOrEqual(1, count($una));
        $this->assertGreaterThanOrEqual(30, count($todas));
        $this->assertSame($qUna, $qTodas, "Conteos: $qUna consultas con pocas filas y $qTodas con " . count($todas));
    }
}
