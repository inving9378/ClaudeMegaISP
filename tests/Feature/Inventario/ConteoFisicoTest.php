<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryMovement;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\ConteoFisicoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #2485 — ciclo completo del conteo físico (técnico). Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class ConteoFisicoTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    public function test_ciclo_crear_contar_cerrar_aprobar_y_revertir(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $tec = $this->usuario('tec');
        $contador = $this->usuario('contador');
        $resp = $this->usuario('responsable');
        $tipo = DB::table('inventory_item_types')->value('id') ?? DB::table('inventory_item_types')->insertGetId(['name' => 'Tipo conteo', 'created_by' => $tec->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($tec);
        $a = InventoryItem::create(['name' => 'Art A conteo', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        $b = InventoryItem::create(['name' => 'Art B conteo', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        InventoryItemStock::create(['inventory_item_id' => $a->id, 'modelable_type' => User::class, 'modelable_id' => $tec->id, 'current_stock' => 10]);
        InventoryItemStock::create(['inventory_item_id' => $b->id, 'modelable_type' => User::class, 'modelable_id' => $tec->id, 'current_stock' => 5]);

        $s = new ConteoFisicoService();
        $c = $s->abrir('tecnico', $tec->id, true, null, null, $contador->id);
        $this->assertSame(2, $c->lines()->count());
        $this->assertNull(collect($s->detalle($c)['lineas'])->first()['sistema'], 'conteo ciego no filtra la cifra del sistema');

        $l = $c->lines()->get()->keyBy('inventory_item_id');
        $s->capturar($c, [['line_id' => $l[$a->id]->id, 'counted' => 8, 'notas' => 'faltan 2'], ['line_id' => $l[$b->id]->id, 'counted' => 5]]);
        $s->cerrar($c, $contador->id);
        $c->refresh();
        $this->assertSame('cerrado', $c->status);
        $this->assertSame(['articulos' => 2, 'contados' => 2, 'con_diferencia' => 1, 'sobrante' => 0, 'faltante' => 2], $s->resumen($c));

        // No hay ajuste automático: la existencia sigue igual hasta aprobar.
        $this->assertSame(10, (int) InventoryItemStock::where('inventory_item_id', $a->id)->sum('current_stock'));
        $this->assertFalse($s->puedeAprobar($c, $contador), 'quien contó no aprueba');

        $s->aprobar($c, $resp->id);
        $this->assertSame(8, (int) InventoryItemStock::where('inventory_item_id', $a->id)->sum('current_stock'));
        $this->assertSame(1, InventoryMovement::where('inventory_count_id', $c->id)->count());

        $s->revertir($c->refresh(), $resp->id);
        $this->assertSame(10, (int) InventoryItemStock::where('inventory_item_id', $a->id)->sum('current_stock'));
        $this->assertSame(2, InventoryMovement::where('inventory_count_id', $c->id)->count());
        $this->assertSame('revertido', $c->refresh()->status);
    }
}
