<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Controllers\Merma\PorReabastecerController;
use App\Modules\Addons\Inventario\Services\StockMinimoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #2924 — Por reabastecer (inventory/por_reabastecer/datos): las consultas no crecen entre 1 y 30 renglones. Correr SOLO por nombre de archivo (megaisp_test). */
class PorReabastecerConsultasTest extends TestCase
{
    use DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $u = new User();
        $l = 'rea_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    /** Crea $n niveles (artículo + almacén), con existencia baja y salidas recientes del almacén a un técnico. */
    private function sembrar(int $n, User $u): void
    {
        $tipo = DB::table('inventory_item_types')->value('id') ?? DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo reabastecer 2924', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $suf = Str::lower(Str::random(5));
        for ($i = 0; $i < $n; $i++) {
            $alm = InventoryStore::create(['name' => "Alm $suf $i", 'description' => 'x']);
            $it = InventoryItem::create(['name' => "Art $suf $i", 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
            DB::table('inventory_stock_levels')->insert(['inventory_item_id' => $it->id, 'inventory_store_id' => $alm->id,
                'minimo' => 10, 'maximo' => 50, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory_item_stocks')->insert(['inventory_item_id' => $it->id, 'modelable_type' => InventoryStore::class,
                'modelable_id' => $alm->id, 'current_stock' => 3, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('inventory_movements')->insert(['inventory_item_id' => $it->id, 'quantity' => 4, 'type' => 'Salida', 'description' => 'x',
                'movementable_from_type' => InventoryStore::class, 'movementable_from_id' => $alm->id,
                'movementable_to_type' => User::class, 'movementable_to_id' => $u->id,
                'status' => 'accepted', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function datos(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(PorReabastecerController::class)->datos(Request::create('/inventory/por_reabastecer/datos', 'GET', ['solo_bajos' => 1]), app(StockMinimoService::class))->getData(true);
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r['filas'], $q];
    }

    public function test_por_reabastecer_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['inventario.alertas_minimo.activo' => true]);
        $u = $this->usuario();
        $this->actingAs($u);

        $this->sembrar(1, $u);
        $this->datos(); // calienta cachés
        [$una, $qUna] = $this->datos();

        $this->sembrar(29, $u);
        [$todas, $qTodas] = $this->datos();

        $this->assertGreaterThanOrEqual(1, count($una));
        $this->assertGreaterThanOrEqual(30, count($todas));
        $this->assertSame($qUna, $qTodas, "Por reabastecer: $qUna consultas con pocas filas y $qTodas con " . count($todas));
    }
}
