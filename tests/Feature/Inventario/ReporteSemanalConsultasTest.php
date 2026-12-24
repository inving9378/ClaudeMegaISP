<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\InventoryStoreMember;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\ReporteSemanalAlmacenService as Svc;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * #2940: el Reporte semanal (inventory/reporte_semanal) no debe hacer más consultas al crecer los renglones.
 * Mismo patrón que TablasInventarioConsultasTest (#2528): datos propios y comparación 1 vs 30 renglones.
 */
class ReporteSemanalConsultasTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions, SiembraModulosInventario;

    private function usuario(string $n): User
    {
        $l = $n . '_' . Str::lower(Str::random(6));
        $u = new User();
        $u->forceFill(['name' => $l, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    /** Crea un almacén con un operador y $n entregas a técnicos distintos, de artículos distintos. */
    private function sembrar(int $n): InventoryStore
    {
        $resp = $this->usuario('resp');
        $op = $this->usuario('op');
        $alm = InventoryStore::create(['name' => 'Alm ' . Str::random(5), 'description' => 'x', 'user_id' => $resp->id]);
        InventoryStoreMember::create(['inventory_store_id' => $alm->id, 'user_id' => $resp->id, 'level' => 'responsable']);
        InventoryStoreMember::create(['inventory_store_id' => $alm->id, 'user_id' => $op->id, 'level' => 'operador']);
        $this->actingAs($op);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo rs2940', 'created_by' => $op->id, 'created_at' => now(), 'updated_at' => now()]));
        for ($i = 0; $i < $n; $i++) {
            $tec = $this->usuario('tec');
            $it = InventoryItem::create(['name' => "Art rs $i " . Str::random(4), 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
            InventoryMovement::create(['inventory_item_id' => $it->id, 'quantity' => $i + 1, 'status' => 'accepted',
                'movementable_from_type' => InventoryStore::class, 'movementable_from_id' => $alm->id,
                'movementable_to_type' => User::class, 'movementable_to_id' => $tec->id]);
        }

        return $alm;
    }

    private function consultas(Svc $svc, InventoryStore $alm): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = $svc->reporteAlmacen($alm, now()->subDay()->toDateString(), now()->addDay()->toDateString());
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$r, $q];
    }

    public function test_reporte_semanal_no_crece_en_consultas_con_los_renglones(): void
    {
        $this->sembrarModulosInventario(); // #2947: megaisp_test no trae las filas de `modules`
        $svc = new Svc();
        $una = $this->sembrar(1);
        $muchas = $this->sembrar(30);

        $this->consultas($svc, $una); // calienta cachés
        [$r1, $q1] = $this->consultas($svc, $una);
        [$r30, $q30] = $this->consultas($svc, $muchas);

        $this->assertCount(1, $r1['filas']);
        $this->assertCount(30, $r30['filas']);
        $this->assertSame($q1, $q30, "El reporte hizo $q1 consultas con 1 renglón y $q30 con 30");
        $this->assertLessThanOrEqual(8, $q30);
    }
}
