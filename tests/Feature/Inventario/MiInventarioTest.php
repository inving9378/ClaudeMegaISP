<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\EntregaColaboradorService;
use App\Modules\Addons\Inventario\Services\MiInventarioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * #2538 — «Mi inventario» del colaborador: cada quien ve solo lo suyo, confirmar y rechazar entregas,
 * devolver un préstamo y pedir cambio por desgaste quedan como solicitud, y la clave apagada no expone nada.
 * Datos inventados. Correr SOLO por nombre de archivo contra megaisp_test.
 */
class MiInventarioTest extends TestCase
{
    use DatabaseTransactions;

    private EntregaColaboradorService $e;

    private MiInventarioService $s;

    protected function setUp(): void
    {
        parent::setUp();
        // El .env del 80 puede traer claves encendidas: cada prueba fija las suyas.
        config(['inventario.candado_por_nivel' => false, 'inventario.entregas_colaborador.activo' => true,
            'inventario.entregas_colaborador.horas_vencimiento' => 24, 'inventario.entregas_colaborador.intentos_codigo' => 5]);
        Notification::fake();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->e = new EntregaColaboradorService();
        $this->s = new MiInventarioService();
    }

    private function u(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function operador(): User
    {
        \Spatie\Permission\Models\Permission::findOrCreate('inventory_movement_edit_inventory_movement', 'web');
        $u = $this->u('Op');
        $u->givePermissionTo('inventory_movement_edit_inventory_movement');

        return $u;
    }

    /** @return array{0:InventoryStore,1:InventoryItem,2:InventoryItem} almacén, herramienta, material */
    private function base(): array
    {
        $autor = $this->u('Autor');
        $this->actingAs($autor);
        $sello = ['created_by' => $autor->id, 'created_at' => now(), 'updated_at' => now()];
        $tHerr = DB::table('inventory_item_types')->insertGetId(['name' => 'tipo herr prueba', 'categoria' => 'herramienta'] + $sello);
        $tMat = DB::table('inventory_item_types')->insertGetId(['name' => 'tipo mat prueba', 'categoria' => 'material'] + $sello);
        $herr = InventoryItem::create(['name' => 'Herramienta prueba', 'initial_stock' => 0, 'inventory_item_type_id' => $tHerr]);
        $mat = InventoryItem::create(['name' => 'Material prueba', 'initial_stock' => 0, 'inventory_item_type_id' => $tMat]);
        $store = InventoryStore::create(['name' => 'Alm prueba mi inventario', 'description' => 'x']);
        foreach ([$herr, $mat] as $i) {
            InventoryItemStock::create(['inventory_item_id' => $i->id, 'modelable_id' => $store->id, 'modelable_type' => InventoryStore::class, 'current_stock' => 10]);
        }

        return [$store, $herr, $mat];
    }

    private function entregar(InventoryStore $s, InventoryItem $i, User $col, User $op, float $cant, string $forma): int
    {
        $l = ['inventory_item_id' => $i->id, 'cantidad' => $cant, 'forma' => $forma, 'estado_articulo' => 'bueno'];
        if ($forma === 'prestamo') {
            $l['regreso_at'] = now()->addHours(8)->format('Y-m-d H:i:s');
        }

        return $this->e->entregar($s->id, $col->id, [$l], $op);
    }

    public function test_cada_quien_ve_solo_lo_suyo_por_pestana(): void
    {
        [$store, $herr, $mat] = $this->base();
        $op = $this->operador(); $col = $this->u('Col'); $otro = $this->u('Otro');
        $this->e->aceptarPorColaborador($this->entregar($store, $herr, $col, $op, 1, 'herramienta'), $col);
        $this->e->aceptarPorColaborador($this->entregar($store, $mat, $col, $op, 3, 'material'), $col);

        $h = $this->s->datos($col->id, 'herramientas');
        $this->assertSame(1, $h['total']);
        $this->assertSame('Herramienta prueba', $h['filas'][0]['articulo']);
        $this->assertSame(['herramientas' => 1, 'material' => 1, 'prestamos' => 0], $h['conteos']);
        $this->assertSame('Material prueba', $this->s->datos($col->id, 'material')['filas'][0]['articulo']);

        // otra persona no ve nada del colaborador
        $o = $this->s->datos($otro->id, 'herramientas');
        $this->assertSame(0, $o['total']);
        $this->assertSame(['herramientas' => 0, 'material' => 0, 'prestamos' => 0], $o['conteos']);
        $this->assertSame([], $o['pendientes']);
    }

    public function test_endpoint_usa_la_sesion_y_no_el_id_del_navegador(): void
    {
        [$store, $herr] = $this->base();
        $op = $this->operador(); $col = $this->u('Col'); $otro = $this->u('Otro');
        $this->e->aceptarPorColaborador($this->entregar($store, $herr, $col, $op, 1, 'herramienta'), $col);

        $r = $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)->actingAs($otro)
            ->getJson('/inventory/mi_inventario/datos?pestana=herramientas&user_id=' . $col->id);
        $r->assertOk();
        $this->assertSame(0, $r->json('total'));
    }

    public function test_pendiente_se_confirma_o_se_rechaza(): void
    {
        [$store, $herr, $mat] = $this->base();
        $op = $this->operador(); $col = $this->u('Col'); $otro = $this->u('Otro');
        $id1 = $this->entregar($store, $mat, $col, $op, 2, 'material');
        $id2 = $this->entregar($store, $herr, $col, $op, 1, 'herramienta');
        $this->assertCount(2, $this->s->datos($col->id, 'material')['pendientes']);
        $this->assertSame(0, $this->s->datos($col->id, 'material')['total']); // aún no es suyo

        try { $this->e->aceptarPorColaborador($id1, $otro); $this->fail('403 esperado'); } catch (HttpException $ex) { $this->assertSame(403, $ex->getStatusCode()); }
        $this->e->aceptarPorColaborador($id1, $col);
        $this->e->rechazar($id2, 'No es la que pedí', $col);

        $d = $this->s->datos($col->id, 'material');
        $this->assertSame(1, $d['total']);
        $this->assertSame([], $d['pendientes']);
        $this->assertSame(0, $this->s->datos($col->id, 'herramientas')['total']);
        $this->assertSame('rechazada', DB::table('inventario_entregas')->where('id', $id2)->value('estado'));
    }

    public function test_devolver_prestamo_queda_como_solicitud_una_vez(): void
    {
        [$store, $herr] = $this->base();
        $op = $this->operador(); $col = $this->u('Col'); $otro = $this->u('Otro');
        $this->e->aceptarPorColaborador($this->entregar($store, $herr, $col, $op, 1, 'prestamo'), $col);

        $p = $this->s->datos($col->id, 'prestamos');
        $this->assertSame(1, $p['total']);
        $linea = $p['filas'][0]['linea_id'];

        try { $this->s->solicitarDevolucion($linea, $otro); $this->fail('404 esperado'); } catch (HttpException $ex) { $this->assertSame(404, $ex->getStatusCode()); }
        $sid = $this->s->solicitarDevolucion($linea, $col, 'Ya terminé');
        $this->assertSame('pendiente', DB::table('inventario_solicitudes_colaborador')->where('id', $sid)->value('estado'));
        $this->assertNotNull($this->s->datos($col->id, 'prestamos')['filas'][0]['devolucion_solicitada_at']);
        // la existencia no se mueve: el almacén la recibe físicamente
        $this->assertSame(1.0, (float) InventoryItemStock::where(['inventory_item_id' => $herr->id, 'modelable_id' => $col->id, 'modelable_type' => User::class])->value('current_stock'));

        $this->expectException(ValidationException::class);
        $this->s->solicitarDevolucion($linea, $col);
    }

    public function test_cambio_por_desgaste_solo_de_su_herramienta(): void
    {
        [$store, $herr, $mat] = $this->base();
        $op = $this->operador(); $col = $this->u('Col'); $otro = $this->u('Otro');
        $this->e->aceptarPorColaborador($this->entregar($store, $herr, $col, $op, 1, 'herramienta'), $col);
        $this->e->aceptarPorColaborador($this->entregar($store, $mat, $col, $op, 1, 'material'), $col);

        try { $this->s->solicitarCambio($herr->id, $otro, 'Gastada'); $this->fail('404 esperado'); } catch (HttpException $ex) { $this->assertSame(404, $ex->getStatusCode()); }
        try { $this->s->solicitarCambio($mat->id, $col, 'Gastada'); $this->fail('material no es herramienta'); } catch (HttpException $ex) { $this->assertSame(404, $ex->getStatusCode()); }

        $sid = $this->s->solicitarCambio($herr->id, $col, 'Punta gastada');
        $f = DB::table('inventario_solicitudes_colaborador')->where('id', $sid)->first();
        $this->assertSame('cambio_desgaste', $f->tipo);
        $this->assertSame((int) $store->id, (int) $f->inventory_store_id);
        $this->assertNotNull($this->s->datos($col->id, 'herramientas')['filas'][0]['cambio_solicitado_at']);
    }

    public function test_clave_apagada_no_expone_nada(): void
    {
        config(['inventario.entregas_colaborador.activo' => false]);
        $col = $this->u('Col');
        $this->withoutMiddleware(\App\Modules\Core\Auth\Middleware\CheckRoutePermission::class)->actingAs($col)
            ->getJson('/inventory/mi_inventario/datos')->assertNotFound();
        $this->actingAs($col)->postJson('/inventory/mi_inventario/cambio/1', ['motivo' => 'x'])->assertStatus(404);
        $this->assertFalse(MiInventarioService::activo());
    }
}
