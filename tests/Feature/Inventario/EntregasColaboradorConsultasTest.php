<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemType;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\EntregaColaboradorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Listado de Entregas a colaborador (inventory/entregas_colaborador/datos): el número de consultas no debe crecer
 * con las filas (mismo patrón que TablasInventarioConsultasTest, #2528).
 */
class EntregasColaboradorConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function usuario(): User
    {
        $u = new User();
        $l = 'ent_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function sembrar(int $n): array
    {
        $alm = InventoryStore::create(['name' => 'Alm ' . Str::random(5), 'description' => 'x']);
        $tipo = InventoryItemType::firstOrCreate(['name' => 'Tipo prueba entregas'], ['type' => 'material', 'description' => 'x']);
        $item = InventoryItem::create(['name' => 'Art ' . Str::random(5), 'inventory_item_type_id' => $tipo->id, 'middle_limit' => 2, 'high_limit' => 10]);
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $colab = $this->usuario();
            $quien = $this->usuario();
            $id = DB::table('inventario_entregas')->insertGetId([
                'folio' => 'T' . Str::upper(Str::random(8)), 'tipo' => 'ENT', 'origen' => 'colaborador',
                'inventory_store_id' => $alm->id, 'tecnico_user_id' => $colab->id, 'entregado_por_user_id' => $quien->id,
                'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ([1, 2] as $q) {
                DB::table('inventario_entrega_lineas')->insert([
                    'entrega_id' => $id, 'inventory_item_id' => $item->id, 'cantidad' => $q, 'forma' => 'definitiva',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $ids[] = $id;
        }

        return [$alm, $ids];
    }

    private function contar(EntregaColaboradorService $s, int $almacen, int $porPagina): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $s->listar(['almacen' => $almacen], 1, $porPagina);
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $n];
    }

    public function test_listado_de_entregas_no_crece_en_consultas_con_las_filas(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $this->actingAs($this->usuario()); // BaseModel llena created_by con el usuario autenticado
        [$alm] = $this->sembrar(30);
        $s = app(EntregaColaboradorService::class);
        $this->contar($s, $alm->id, 1); // calienta cachés

        [$una, $qUna] = $this->contar($s, $alm->id, 1);
        [$todas, $qTodas] = $this->contar($s, $alm->id, 30);

        $this->assertCount(1, $una['filas']);
        $this->assertCount(30, $todas['filas']);
        $this->assertSame(30, $todas['total']);
        $this->assertCount(2, $todas['filas'][0]['lineas']);
        $this->assertSame($qUna, $qTodas, "El listado hizo $qUna consultas con 1 renglón y $qTodas con 30");
        $this->assertLessThanOrEqual(8, $qTodas);
    }
}
