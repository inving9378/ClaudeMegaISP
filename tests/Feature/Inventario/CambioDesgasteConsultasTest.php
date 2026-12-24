<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\CambioDesgasteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

/**
 * Seguimiento de #2528: la lista de cambios por desgaste (E7, #2542) hace las mismas consultas con 1 que con 30
 * renglones, en el listado del almacén y en «mis solicitudes». Datos inventados; correr SOLO por nombre de archivo.
 */
class CambioDesgasteConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function u(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function sembrar(int $n, int $colaboradorId, int $solicitaId): void
    {
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo cq', 'created_by' => $solicitaId, 'created_at' => now(), 'updated_at' => now()]));
        $sfx = Str::lower(Str::random(5));
        for ($i = 0; $i < $n; $i++) {
            $item = InventoryItem::create(['name' => "Herr cq $sfx $i", 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
            DB::table('inventario_cambios_desgaste')->insert([
                'folio' => "CQ-$sfx-$i", 'estado' => 'solicitado', 'origen' => 'colaborador',
                'colaborador_user_id' => $colaboradorId, 'inventory_item_id' => $item->id, 'cantidad' => 1,
                'motivo' => 'desgaste', 'solicitado_por_user_id' => $solicitaId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function contar(callable $f): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $f();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $n];
    }

    public function test_listados_de_cambios_no_crecen_en_consultas_con_los_renglones(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        config(['inventario.cambios_desgaste.activo' => true]);
        $s = new CambioDesgasteService();
        $a = $this->u('ColA');
        $b = $this->u('ColB');
        $sol = $this->u('Solicita');
        $this->actingAs($sol);
        $this->sembrar(1, $a->id, $sol->id);
        $this->sembrar(30, $b->id, $sol->id);

        $s->listar(['colaborador' => $a->id]); // calienta
        [$una, $qUna] = $this->contar(fn () => $s->listar(['colaborador' => $a->id]));
        [$todas, $qTodas] = $this->contar(fn () => $s->listar(['colaborador' => $b->id]));
        $this->assertCount(1, $una['filas']);
        $this->assertCount(25, $todas['filas']); // una página
        $this->assertSame(30, $todas['total']);
        $this->assertSame($qUna, $qTodas, "listar: las consultas crecieron $qUna → $qTodas");

        [$mUna, $qmUna] = $this->contar(fn () => $s->mias($a->id));
        [$mTodas, $qmTodas] = $this->contar(fn () => $s->mias($b->id));
        $this->assertCount(1, $mUna);
        $this->assertCount(30, $mTodas);
        $this->assertSame($qmUna, $qmTodas, "mias: las consultas crecieron $qmUna → $qmTodas");
    }
}
