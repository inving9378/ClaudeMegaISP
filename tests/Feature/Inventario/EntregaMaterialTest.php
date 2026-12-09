<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\EntregaMaterialService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #2487 — entrega con folio, confirmación, devolución. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class EntregaMaterialTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Las pruebas leen el .env del 80, donde el candado por nivel (#2375) está encendido. Esta prueba es del flujo de
        // entregas, no del candado (ese lo prueba NivelesAlmacenTest): se fija apagado aquí y no se da por hecho el default.
        config(['inventario.candado_por_nivel' => false]);
    }

    private function u(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function item(): InventoryItem
    {
        // BaseModel firma created_by con el usuario en sesión, y la base de pruebas limpia tiene llaves foráneas a users:
        // se entra con un usuario creado aquí antes de crear tipos, artículos y existencias.
        $autor = $this->u('Autor');
        $this->actingAs($autor);
        $tipo = (int) (\Illuminate\Support\Facades\DB::table('inventory_item_types')->value('id') ?: \Illuminate\Support\Facades\DB::table('inventory_item_types')->insertGetId(['name' => 'tipo entrega', 'created_by' => $autor->id, 'created_at' => now(), 'updated_at' => now()]));

        return InventoryItem::create(['name' => 'Art prueba entrega', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
    }

    private function stock($item, $id, $type, $n): void
    {
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type, 'current_stock' => $n]);
    }

    private function cur($item, $id, $type): float
    {
        return (float) (InventoryItemStock::where(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type])->value('current_stock') ?? 0);
    }

    public function test_entrega_pendiente_acepta_y_devolucion_parcial(): void
    {
        config(['inventario.entregas_habilitado' => false]);
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $item = $this->item();
        $this->stock($item, $store->id, InventoryStore::class, 10);
        $s = new EntregaMaterialService();

        $id = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 4]], $op);
        $d = $s->detalle($id);
        $this->assertStringStartsWith('ENT-', $d['folio']);
        $this->assertSame('pendiente', $d['estado']);
        $this->assertSame(0.0, $this->cur($item, $tec->id, User::class));

        // No se puede entregar dos veces lo reservado
        try { $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 7]], $op); $this->fail('debió fallar'); } catch (\Illuminate\Validation\ValidationException $e) { $this->assertTrue(true); }

        $s->aceptar($id, $tec);
        $this->assertSame(4.0, $this->cur($item, $tec->id, User::class));
        $this->assertSame(6.0, $this->cur($item, $store->id, InventoryStore::class));
        $this->assertSame('aceptada', $s->detalle($id)['estado']);

        $dev = $s->crear('DEV', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 1]], $tec);
        $this->assertStringStartsWith('DEV-', $s->detalle($dev)['folio']);
        $s->aceptar($dev, $this->conPermiso($op));
        $this->assertSame(3.0, $this->cur($item, $tec->id, User::class));
        $this->assertSame(7.0, $this->cur($item, $store->id, InventoryStore::class));
    }

    private function conPermiso(User $u): User
    {
        \Spatie\Permission\Models\Permission::findOrCreate('inventory_movement_edit_inventory_movement', 'web');
        $u->givePermissionTo('inventory_movement_edit_inventory_movement');

        return $u;
    }

    public function test_diferencia_libera_reserva_y_ajeno_no_confirma(): void
    {
        $op = $this->u('Op'); $tec = $this->u('Tec'); $otro = $this->u('Otro');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $item = $this->item();
        $this->stock($item, $store->id, InventoryStore::class, 5);
        $s = new EntregaMaterialService();
        $id = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 5]], $op);
        try { $s->aceptar($id, $otro); $this->fail('403 esperado'); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $s->reportarDiferencia($id, 'Llegaron 3', $tec);
        $this->assertSame('en_disputa', $s->detalle($id)['estado']);
        $this->assertSame(5.0, $this->cur($item, $store->id, InventoryStore::class));
        // la reserva se liberó: se puede volver a entregar
        $this->assertNotNull($s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 5]], $op));
    }

    /** #2607: cancelar una entrega pendiente de dos renglones libera lo apartado, no deja comprobante y la saca de la lista normal. */
    public function test_cancelada_libera_existencias_sin_comprobante_y_fuera_de_la_lista(): void
    {
        config(['inventario.entregas_habilitado' => true]);
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $a = $this->item(); $b = $this->item();
        $this->stock($a, $store->id, InventoryStore::class, 10);
        $this->stock($b, $store->id, InventoryStore::class, 6);
        $libre = fn ($i) => $this->cur($i, $store->id, InventoryStore::class)
            - (float) \App\Models\InventoryReservation::where(['inventory_item_id' => $i->id, 'modelable_id' => $store->id, 'modelable_type' => InventoryStore::class])->sum('quantity');
        $antes = [$libre($a), $libre($b)];
        $s = new EntregaMaterialService();

        $id = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $a->id, 'cantidad' => 4], ['inventory_item_id' => $b->id, 'cantidad' => 2]], $op);
        $this->assertSame([6.0, 4.0], [$libre($a), $libre($b)]);
        $this->assertFalse($s->detalle($id)['tiene_comprobante'], 'una pendiente no tiene comprobante');
        $folio = $s->detalle($id)['folio'];

        $s->cancelar($id, $this->conPermiso($op));
        $this->assertSame($antes, [$libre($a), $libre($b)]);
        $this->assertSame(0.0, $this->cur($a, $tec->id, User::class));

        // Rastro interno: la fila y los movimientos se conservan, con quién la creó, quién la canceló y el folio.
        $fila = \Illuminate\Support\Facades\DB::table('inventario_entregas')->find($id);
        $this->assertSame('cancelada', $fila->estado);
        $this->assertSame([$op->id, $op->id], [(int) $fila->entregado_por_user_id, (int) $fila->resuelta_por_user_id]);
        $this->assertNotNull($fila->resuelta_at);
        $movs = \App\Models\InventoryMovement::whereIn('id', \Illuminate\Support\Facades\DB::table('inventario_entrega_lineas')->where('entrega_id', $id)->pluck('inventory_movement_id'))->pluck('description');
        $this->assertCount(2, $movs);
        $movs->each(fn ($d) => $this->assertStringContainsString($folio, $d));

        // El folio no se reutiliza.
        $otra = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $a->id, 'cantidad' => 1]], $op);
        $this->assertNotSame($folio, $s->detalle($otra)['folio']);

        $this->actingAs($op);
        $this->get('/inventory/entregas/' . $id . '/comprobante')->assertNotFound();
        $ids = collect($this->getJson('/inventory/entregas/datos')->assertOk()->json('entregas'))->pluck('id');
        $this->assertNotContains($id, $ids);
        $this->assertContains($otra, $ids);
        $this->assertFalse($this->getJson('/inventory/entregas/datos')->json('puede_ver_canceladas'));
        $this->getJson('/inventory/entregas/datos?estado=cancelada')->assertForbidden();

        \Spatie\Permission\Models\Permission::findOrCreate(EntregaMaterialService::PERMISO_VER_CANCELADAS, 'web');
        $aud = $this->u('Aud');
        $aud->givePermissionTo(EntregaMaterialService::PERMISO_VER_CANCELADAS);
        $this->actingAs($aud);
        $this->assertTrue($this->getJson('/inventory/entregas/datos')->json('puede_ver_canceladas'));
        $canc = collect($this->getJson('/inventory/entregas/datos?estado=cancelada')->assertOk()->json('entregas'));
        $this->assertContains($id, $canc->pluck('id'));
        $this->assertFalse($canc->firstWhere('id', $id)['tiene_comprobante']);
    }

    /** #2607: la entrega aceptada sí genera su comprobante. */
    public function test_aceptada_genera_comprobante(): void
    {
        config(['inventario.entregas_habilitado' => true]);
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class);
        $op = $this->u('Op'); $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm prueba', 'description' => 'x']);
        $item = $this->item();
        $this->stock($item, $store->id, InventoryStore::class, 5);
        $s = new EntregaMaterialService();
        $id = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 2]], $op);
        $this->actingAs($tec);
        $this->get('/inventory/entregas/' . $id . '/comprobante')->assertNotFound();
        $s->aceptar($id, $tec);
        $this->assertTrue($s->detalle($id)['tiene_comprobante']);
        $r = $this->get('/inventory/entregas/' . $id . '/comprobante')->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $r->headers->get('content-type'));
    }
}
