<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\EntregaColaboradorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * #2537 — entrega a colaborador con confirmación: apartado mientras está pendiente, aceptar (código/portal) cambia
 * el responsable, rechazar y vencer liberan, la excepción queda marcada. Datos inventados.
 * Correr SOLO por nombre de archivo contra megaisp_test.
 */
class EntregaColaboradorTest extends TestCase
{
    use DatabaseTransactions;

    private EntregaColaboradorService $s;

    protected function setUp(): void
    {
        parent::setUp();
        // El .env del 80 puede traer claves encendidas: cada prueba fija las suyas.
        config(['inventario.candado_por_nivel' => false, 'inventario.entregas_colaborador.activo' => true,
            'inventario.entregas_colaborador.horas_vencimiento' => 24, 'inventario.entregas_colaborador.intentos_codigo' => 5]);
        Notification::fake();
        // La caché de permisos es por checkout (CACHE_DRIVER=file) y puede traer ids de otra base.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->s = new EntregaColaboradorService();
    }

    private function u(string $n): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();

        return $u;
    }

    private function conPermiso(User $u): User
    {
        \Spatie\Permission\Models\Permission::findOrCreate('inventory_movement_edit_inventory_movement', 'web');
        $u->givePermissionTo('inventory_movement_edit_inventory_movement');

        return $u;
    }

    /** @return array{0:InventoryStore,1:InventoryItem} */
    private function base(float $existencia): array
    {
        $autor = $this->u('Autor');
        $this->actingAs($autor);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo entrega', 'created_by' => $autor->id, 'created_at' => now(), 'updated_at' => now()]));
        $item = InventoryItem::create(['name' => 'Art prueba colaborador', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        $store = InventoryStore::create(['name' => 'Alm prueba colaborador', 'description' => 'x']);
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $store->id, 'modelable_type' => InventoryStore::class, 'current_stock' => $existencia]);

        return [$store, $item];
    }

    private function cur(InventoryItem $item, int $id, string $type): float
    {
        return (float) (InventoryItemStock::where(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type])->value('current_stock') ?? 0);
    }

    private function fila(int $id): object
    {
        return DB::table('inventario_entregas')->where('id', $id)->first();
    }

    private function entregar(InventoryStore $store, InventoryItem $item, User $col, User $op, float $cant, string $forma = 'herramienta'): int
    {
        $l = ['inventory_item_id' => $item->id, 'cantidad' => $cant, 'forma' => $forma, 'estado_articulo' => 'bueno'];
        if ($forma === 'prestamo') {
            $l['regreso_at'] = now()->addHours(8)->format('Y-m-d H:i:s');
        }

        return $this->s->entregar($store->id, $col->id, [$l], $op);
    }

    public function test_nace_pendiente_y_apartada_no_se_entrega_a_otro(): void
    {
        [$store, $item] = $this->base(5);
        $op = $this->conPermiso($this->u('Op')); $col = $this->u('Col'); $otro = $this->u('Otro');

        $id = $this->entregar($store, $item, $col, $op, 4, 'prestamo');
        $e = $this->fila($id);
        $this->assertSame('pendiente', $e->estado);
        $this->assertSame('colaborador', $e->origen);
        $this->assertStringStartsWith('ENT-', $e->folio);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $e->codigo_confirmacion);
        $this->assertNotNull($e->vence_at);
        $this->assertSame('prestamo', DB::table('inventario_entrega_lineas')->where('entrega_id', $id)->value('forma'));
        // la existencia sigue en el almacén, sin pasar al colaborador
        $this->assertSame(5.0, $this->cur($item, $store->id, InventoryStore::class));
        $this->assertSame(0.0, $this->cur($item, $col->id, User::class));

        // lo apartado no se puede entregar a otra persona
        $this->expectException(ValidationException::class);
        $this->entregar($store, $item, $otro, $op, 2);
    }

    public function test_aceptar_con_codigo_cambia_el_responsable(): void
    {
        [$store, $item] = $this->base(5);
        $op = $this->conPermiso($this->u('Op')); $col = $this->u('Col');
        $id = $this->entregar($store, $item, $col, $op, 3);
        $codigo = $this->fila($id)->codigo_confirmacion;

        try {
            $this->s->aceptarConCodigo($id, $codigo === '000000' ? '111111' : '000000', $op);
            $this->fail('el código equivocado debió fallar');
        } catch (ValidationException $ex) {
            $this->assertSame(1, (int) $this->fila($id)->intentos_codigo);
        }
        $this->assertSame('pendiente', $this->fila($id)->estado);

        $this->s->aceptarConCodigo($id, $codigo, $op);
        $e = $this->fila($id);
        $this->assertSame('aceptada', $e->estado);
        $this->assertSame('codigo', $e->confirmada_via);
        $this->assertSame((int) $op->id, (int) $e->resuelta_por_user_id);
        $this->assertSame(3.0, $this->cur($item, $col->id, User::class));
        $this->assertSame(2.0, $this->cur($item, $store->id, InventoryStore::class));
    }

    public function test_aceptar_desde_el_portal_solo_el_colaborador(): void
    {
        [$store, $item] = $this->base(5);
        $op = $this->conPermiso($this->u('Op')); $col = $this->u('Col'); $otro = $this->u('Otro');
        $id = $this->entregar($store, $item, $col, $op, 2, 'material');
        $this->assertCount(1, $this->s->misPendientes($col->id));

        try { $this->s->aceptarPorColaborador($id, $otro); $this->fail('403 esperado'); } catch (HttpException $ex) { $this->assertSame(403, $ex->getStatusCode()); }
        $this->s->aceptarPorColaborador($id, $col);
        $this->assertSame('portal', $this->fila($id)->confirmada_via);
        $this->assertSame(2.0, $this->cur($item, $col->id, User::class));
    }

    public function test_rechazar_con_motivo_libera(): void
    {
        [$store, $item] = $this->base(5);
        $op = $this->conPermiso($this->u('Op')); $col = $this->u('Col'); $otro = $this->u('Otro');
        $id = $this->entregar($store, $item, $col, $op, 5);

        try { $this->s->rechazar($id, '', $col); $this->fail('motivo obligatorio'); } catch (ValidationException $ex) { $this->assertTrue(true); }
        $this->s->rechazar($id, 'No era lo que pedí', $col);
        $e = $this->fila($id);
        $this->assertSame('rechazada', $e->estado);
        $this->assertSame('No era lo que pedí', $e->motivo_rechazo);
        $this->assertSame(5.0, $this->cur($item, $store->id, InventoryStore::class));
        $this->assertSame(0.0, $this->cur($item, $col->id, User::class));
        // liberado: ya se puede entregar a otra persona
        $this->assertNotNull($this->entregar($store, $item, $otro, $op, 5));
    }

    public function test_vencer_a_las_24_horas_libera(): void
    {
        [$store, $item] = $this->base(5);
        $op = $this->conPermiso($this->u('Op')); $col = $this->u('Col'); $otro = $this->u('Otro');
        $id = $this->entregar($store, $item, $col, $op, 5);

        $this->assertSame(0, $this->s->vencerPendientes()); // aún dentro del plazo
        DB::table('inventario_entregas')->where('id', $id)->update(['vence_at' => now()->subMinute()]);
        $this->assertSame(1, $this->s->vencerPendientes());
        $this->assertSame('vencida', $this->fila($id)->estado);
        $this->assertNotNull($this->entregar($store, $item, $otro, $op, 5));
    }

    public function test_excepcion_del_responsable_queda_marcada(): void
    {
        [$store, $item] = $this->base(5);
        $op = $this->conPermiso($this->u('Op')); $col = $this->u('Col'); $ajeno = $this->u('Ajeno');
        $id = $this->entregar($store, $item, $col, $op, 1);

        try { $this->s->aceptarPorExcepcion($id, 'Sin teléfono', $ajeno); $this->fail('403 esperado'); } catch (HttpException $ex) { $this->assertSame(403, $ex->getStatusCode()); }
        $this->s->aceptarPorExcepcion($id, 'Sin teléfono a la mano', $op);
        $e = $this->fila($id);
        $this->assertSame('aceptada', $e->estado);
        $this->assertSame('excepcion', $e->confirmada_via);
        $this->assertTrue((bool) $e->excepcion);
        $this->assertSame('Sin teléfono a la mano', $e->excepcion_motivo);
        $this->assertSame((int) $op->id, (int) $e->excepcion_por_user_id);
        $this->assertSame(1.0, $this->cur($item, $col->id, User::class));
    }
}
