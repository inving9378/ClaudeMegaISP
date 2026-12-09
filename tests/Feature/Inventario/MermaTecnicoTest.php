<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\MermaTecnicoService;
use App\Modules\Addons\MapaRed\Models\MapaRedDrop;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #2449 — merma por técnico (solo lectura). Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class MermaTecnicoTest extends TestCase
{
    use DatabaseTransactions;

    private function tec(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function mov($item, $q, $toT, $toId, $fromT, $fromId, $desc = 'x'): void
    {
        DB::table('inventory_movements')->insert(['inventory_item_id' => $item, 'quantity' => $q, 'type' => $fromT ? 'Salida' : 'Entrada',
            'description' => $desc, 'movementable_to_type' => $toT, 'movementable_to_id' => $toId, 'movementable_from_type' => $fromT,
            'movementable_from_id' => $fromId, 'status' => 'accepted', 'created_by' => User::query()->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_reporte_por_tecnico_con_comparativo_de_metros(): void
    {
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['inventario.holgura_drop' => ['porcentaje' => 10, 'minimo_m' => 5]]);
        $a = $this->tec('tecA');
        $b = $this->tec('tecB');
        $this->actingAs($a);
        $alm = InventoryStore::create(['name' => 'alm', 'description' => 'alm']);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo merma', 'created_by' => $a->id, 'created_at' => now(), 'updated_at' => now()]));
        $ont = InventoryItem::create(['name' => 'ONT prueba merma', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        $fibra = InventoryItem::create(['name' => 'Fibra prueba merma', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        DB::table('inventory_items')->where('id', $fibra->id)->update(['unidad' => 'metro']);

        // A recibe 5 ONT, usa 2 en dos órdenes, devuelve 1, le quedan 2.
        $this->mov($ont->id, 5, User::class, $a->id, InventoryStore::class, $alm->id);
        $this->mov($ont->id, 1, Task::class, 9001, User::class, $a->id);
        $this->mov($ont->id, 1, Task::class, 9002, User::class, $a->id);
        $this->mov($ont->id, 1, InventoryStore::class, $alm->id, User::class, $a->id);
        DB::table('inventory_item_stocks')->insert(['inventory_item_id' => $ont->id, 'modelable_type' => User::class, 'modelable_id' => $a->id, 'current_stock' => 2, 'created_at' => now(), 'updated_at' => now()]);
        // B recibe 100 m y gasta 130 en un drop de ~111 m (sugerido ~122 m).
        $d = MapaRedDrop::create(['enlace_servicio_id' => 900401, 'lat_origen' => 19.4, 'lng_origen' => -99.1, 'lat_fin' => 19.401, 'lng_fin' => -99.1]);
        $this->mov($fibra->id, 100, User::class, $b->id, InventoryStore::class, $alm->id);
        $this->mov($fibra->id, 130, User::class, $b->id, User::class, $b->id, "Fibra de drop #{$d->id} (130 m)");

        $r = collect((new MermaTecnicoService)->reporte(null, null, null, $ont->id));
        $fa = $r->firstWhere('user_id', $a->id);
        $this->assertEquals([5, 2, 1, 2], [$fa['recibido'], $fa['consumido'], $fa['devuelto'], $fa['tiene_hoy']]);
        $this->assertNull($fa['sugerida']);

        $f = collect((new MermaTecnicoService)->reporte(null, null, $b->id, $fibra->id))->first();
        $this->assertEquals(100, $f['recibido']);   // la salida a sí mismo no cuenta como recibido
        $this->assertEquals(130, $f['consumido']);
        $this->assertGreaterThan(110, $f['sugerida']);
        $this->assertEqualsWithDelta(($f['consumido'] - $f['sugerida']) / $f['sugerida'] * 100, $f['desvio_pct'], 0.1);

        // Filtro de periodo: nada en el futuro.
        $this->assertCount(0, (new MermaTecnicoService)->reporte(now()->addYear()->toDateString(), null, $b->id, $fibra->id));
    }

    public function test_opciones_lista_tecnicos_y_articulos_con_nombre(): void
    {
        $a = $this->tec('tecOpc');
        $this->actingAs($a);
        $alm = InventoryStore::create(['name' => 'alm2', 'description' => 'alm2']);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo merma', 'created_by' => $a->id, 'created_at' => now(), 'updated_at' => now()]));
        $it = InventoryItem::create(['name' => 'Articulo opciones', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        $this->mov($it->id, 1, User::class, $a->id, InventoryStore::class, $alm->id);

        $d = (new \App\Modules\Addons\Inventario\Controllers\Merma\MermaTecnicoController)->opciones()->getData(true);
        $this->assertContains(['id' => $a->id, 'nombre' => 'tecOpc'], $d['tecnicos']);
        $this->assertContains(['id' => $it->id, 'nombre' => 'Articulo opciones'], $d['articulos']);
    }
}
