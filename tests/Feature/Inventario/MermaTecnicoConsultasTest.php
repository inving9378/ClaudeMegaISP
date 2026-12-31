<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryStore;
use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Inventario\Controllers\Merma\MermaTecnicoController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #2924 — Merma de técnico (inventory/merma_tecnico/datos): las consultas no crecen entre 1 y 30 técnicos. Correr SOLO por nombre de archivo (megaisp_test). */
class MermaTecnicoConsultasTest extends TestCase
{
    use DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $u = new User();
        $l = 'mer_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function mov(int $item, float $q, string $toT, int $toId, string $fromT, int $fromId, ?int $porUsuario = null): void
    {
        DB::table('inventory_movements')->insert(['inventory_item_id' => $item, 'quantity' => $q, 'type' => 'Salida', 'description' => 'x',
            'movementable_to_type' => $toT, 'movementable_to_id' => $toId, 'movementable_from_type' => $fromT, 'movementable_from_id' => $fromId,
            'status' => 'accepted', 'created_by' => $porUsuario ?? $fromId, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Crea $n técnicos con un artículo cada uno: recibe 5, consume 2 en una orden y tiene 3. */
    private function sembrar(int $n): void
    {
        $adm = $this->usuario();
        $alm = InventoryStore::create(['name' => 'Alm merma 2924', 'description' => 'x']);
        $tipo = DB::table('inventory_item_types')->value('id') ?? DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo merma 2924', 'created_by' => $adm->id, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < $n; $i++) {
            $t = $this->usuario();
            $it = InventoryItem::create(['name' => 'Art merma ' . Str::lower(Str::random(5)), 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
            $this->mov($it->id, 5, User::class, $t->id, InventoryStore::class, $alm->id, $adm->id);
            $this->mov($it->id, 2, Task::class, 9000 + $i, User::class, $t->id);
            DB::table('inventory_item_stocks')->insert(['inventory_item_id' => $it->id, 'modelable_type' => User::class, 'modelable_id' => $t->id,
                'current_stock' => 3, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function datos(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = app(MermaTecnicoController::class)->datos(Request::create('/inventory/merma_tecnico/datos', 'GET'))->getData(true);
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r['filas'], $q];
    }

    public function test_merma_de_tecnico_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->actingAs($this->usuario());

        $this->sembrar(1);
        $this->datos(); // calienta cachés
        [$una, $qUna] = $this->datos();

        $this->sembrar(29);
        [$todas, $qTodas] = $this->datos();

        $this->assertGreaterThanOrEqual(1, count($una));
        $this->assertGreaterThanOrEqual(30, count($todas));
        $this->assertSame($qUna, $qTodas, "Merma de técnico: $qUna consultas con pocas filas y $qTodas con " . count($todas));
    }
}
