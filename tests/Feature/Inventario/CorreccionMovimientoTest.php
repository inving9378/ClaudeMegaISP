<?php

namespace Tests\Feature\Inventario;

use App\Http\Controllers\Utils\ComunConstantsController as C;
use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryMovement;
use App\Models\InventoryStore;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\CorreccionMovimientoService;
use App\Modules\Addons\Inventario\Services\EntregaMaterialService;
use App\Modules\Addons\Inventario\Services\MovimientoPresentacion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** #2615 — Movimientos: origen/destino, documento, «Corregir» y entregas canceladas. Datos inventados. Correr SOLO por nombre de archivo (megaisp_test). */
class CorreccionMovimientoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Las pruebas leen el .env del 80: se FIJAN las claves, no se da por hecho su default.
        config(['inventario.candado_por_nivel' => false, 'inventario.corregir_movimientos' => true]);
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

    private function item(): InventoryItem
    {
        $autor = $this->u('Autor');
        $this->actingAs($autor);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo corr', 'created_by' => $autor->id, 'created_at' => now(), 'updated_at' => now()]));

        return InventoryItem::create(['name' => 'Art prueba corr', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
    }

    private function stock($item, $id, $type, $n): void
    {
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type, 'current_stock' => $n]);
    }

    private function cur($item, $id, $type): float
    {
        return (float) (InventoryItemStock::where(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type])->value('current_stock') ?? 0);
    }

    private function mov($item, array $extra): InventoryMovement
    {
        return InventoryMovement::create(array_merge(['inventory_item_id' => $item->id, 'quantity' => 3, 'type' => C::INVENTORY_MOVEMENT_TYPE_ENTRADA,
            'description' => 'x', 'status' => C::INVENTORY_MOVEMENT_ACCEPTED], $extra));
    }

    /** Asignación almacén → técnico ya aceptada (existencia ya movida). */
    private function escenario(): array
    {
        $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm corr', 'description' => 'x']);
        $item = $this->item();
        $this->stock($item, $store->id, InventoryStore::class, 7);
        $this->stock($item, $tec->id, User::class, 3);
        $m = $this->mov($item, ['movementable_from_id' => $store->id, 'movementable_from_type' => InventoryStore::class,
            'movementable_to_id' => $tec->id, 'movementable_to_type' => User::class]);

        return [$item, $store, $tec, $m];
    }

    public function test_correccion_crea_movimiento_contrario_y_ajusta_existencia_una_vez(): void
    {
        [$item, $store, $tec, $m] = $this->escenario();
        $op = $this->conPermiso($this->u('Op'));

        $nuevo = (new CorreccionMovimientoService())->corregir($m->id, 'Se asignó al técnico equivocado', $op);

        $this->assertSame(10.0, $this->cur($item, $store->id, InventoryStore::class));
        $this->assertSame(0.0, $this->cur($item, $tec->id, User::class));
        $this->assertSame($m->id, (int) $nuevo->corrige_movimiento_id);
        $this->assertSame([User::class, (int) $tec->id, InventoryStore::class, (int) $store->id],
            [$nuevo->movementable_from_type, (int) $nuevo->movementable_from_id, $nuevo->movementable_to_type, (int) $nuevo->movementable_to_id]);
        $orig = $m->fresh();
        $this->assertSame($nuevo->id, (int) $orig->corregido_por_movimiento_id);
        $this->assertSame('3', (string) $orig->quantity, 'el original no se edita');

        // Bitácora: quién, motivo, original y nuevo.
        $log = DB::table('activity_log')->where('log_name', 'inventario')->where('subject_id', $nuevo->id)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($op->id, (int) $log->causer_id);
        $props = json_decode($log->properties, true);
        $this->assertSame([$m->id, $nuevo->id, 'Se asignó al técnico equivocado'], [$props['movimiento_original'], $props['movimiento_correccion'], $props['motivo']]);

        // Se presenta como Corrección y el original como corregido; ninguno ofrece «Corregir».
        $pres = (new MovimientoPresentacion())->preparar(collect([$orig, $nuevo]));
        $pn = $pres->de($nuevo);
        $this->assertSame('Corrección', $pn['etiqueta'][0]);
        $this->assertStringStartsWith('Corrige el ' . $m->id . ' · ', $pn['documento']['texto']);
        $this->assertFalse(MovimientoPresentacion::corregible($nuevo, $pn));
        $this->assertFalse(MovimientoPresentacion::corregible($orig, $pres->de($orig)));
    }

    public function test_no_se_corrige_dos_veces_ni_la_correccion(): void
    {
        [$item, $store, $tec, $m] = $this->escenario();
        $op = $this->conPermiso($this->u('Op'));
        $s = new CorreccionMovimientoService();
        $nuevo = $s->corregir($m->id, 'motivo uno', $op);

        foreach ([$m->id, $nuevo->id] as $id) {
            try {
                $s->corregir($id, 'motivo dos', $op);
                $this->fail('debió negarse');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('movimiento', $e->errors());
            }
        }
        $this->assertSame(10.0, $this->cur($item, $store->id, InventoryStore::class), 'la existencia se ajustó una sola vez');
        $this->assertSame(1, InventoryMovement::where('corrige_movimiento_id', $m->id)->count());
    }

    public function test_sin_permiso_sin_clave_o_sin_motivo_se_niega(): void
    {
        [$item, $store, $tec, $m] = $this->escenario();
        $s = new CorreccionMovimientoService();
        try {
            $s->corregir($m->id, 'x', $this->u('SinPermiso'));
            $this->fail('403 esperado');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $op = $this->conPermiso($this->u('Op'));
        try {
            $s->corregir($m->id, '   ', $op);
            $this->fail('motivo obligatorio');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('motivo', $e->errors());
        }

        config(['inventario.corregir_movimientos' => false]);
        try {
            $s->corregir($m->id, 'x', $op);
            $this->fail('403 con la clave apagada');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(7.0, $this->cur($item, $store->id, InventoryStore::class));
        $this->assertNull($m->fresh()->corregido_por_movimiento_id);
    }

    /** Corregir exige el permiso de administrar movimientos y Ver el de ver movimientos (check_route_permission). */
    public function test_rutas_amarradas_a_su_permiso(): void
    {
        $mapa = config('route_permission');
        $this->assertContains('/inventory/inventory_movement/corregir/{id}', $mapa['inventory_movement_edit_inventory_movement']);
        $this->assertContains('/inventory/inventory_movement/ver/{id}', $mapa['inventory_movement_view_inventory_movement']);
        $this->assertNotContains('/inventory/inventory_movement/corregir/{id}', $mapa['inventory_movement_view_inventory_movement']);

        [$item, $store, $tec, $m] = $this->escenario();
        $d = (new MovimientoPresentacion())->preparar(collect([$m]))->detalle($m->fresh(['inventory_item', 'user']));
        $this->assertSame(['Entrega', 'Almacén', 'Técnico'], [$d['movimiento'], $d['origen']['tipo'], $d['destino']['tipo']]);
    }

    public function test_no_corrige_si_el_destino_ya_no_tiene_la_cantidad(): void
    {
        [$item, $store, $tec, $m] = $this->escenario();
        InventoryItemStock::where(['inventory_item_id' => $item->id, 'modelable_id' => $tec->id, 'modelable_type' => User::class])->update(['current_stock' => 1]);
        try {
            (new CorreccionMovimientoService())->corregir($m->id, 'x', $this->conPermiso($this->u('Op')));
            $this->fail('debió negarse');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('movimiento', $e->errors());
        }
        $this->assertSame(7.0, $this->cur($item, $store->id, InventoryStore::class));
    }

    public function test_correccion_de_ingreso_de_proveedor_solo_resta_del_almacen(): void
    {
        $item = $this->item();
        $store = InventoryStore::create(['name' => 'Alm corr', 'description' => 'x']);
        $this->stock($item, $store->id, InventoryStore::class, 5);
        $reg = $this->u('Registra');
        $m = $this->mov($item, ['movementable_from_id' => $reg->id, 'movementable_from_type' => User::class,
            'movementable_to_id' => $store->id, 'movementable_to_type' => InventoryStore::class]);

        (new CorreccionMovimientoService())->corregir($m->id, 'Ingreso capturado de más', $this->conPermiso($this->u('Op')));
        $this->assertSame(2.0, $this->cur($item, $store->id, InventoryStore::class));
        $this->assertSame(0.0, $this->cur($item, $reg->id, User::class), 'quien registró el ingreso no recibe existencia');
    }

    /** Origen y destino con su tipo por cada clase de movimiento; los viejos sin documento no fallan. */
    public function test_presentacion_por_tipo_de_movimiento(): void
    {
        $item = $this->item();
        $store = InventoryStore::create(['name' => 'Alm pres', 'description' => 'x']);
        $tec = $this->u('Tec');
        $reg = $this->u('Reg');
        $ingreso = $this->mov($item, ['movementable_from_id' => $reg->id, 'movementable_from_type' => User::class, 'movementable_to_id' => $store->id, 'movementable_to_type' => InventoryStore::class]);
        $ajuste = $this->mov($item, ['description' => 'Ajuste por conteo', 'movementable_from_id' => $reg->id, 'movementable_from_type' => User::class, 'movementable_to_id' => $store->id, 'movementable_to_type' => InventoryStore::class]);
        $merma = $this->mov($item, ['type' => 'Salida', 'description' => 'Merma por daño', 'movementable_from_id' => $store->id, 'movementable_from_type' => InventoryStore::class, 'movementable_to_id' => $reg->id, 'movementable_to_type' => User::class]);
        $asig = $this->mov($item, ['movementable_from_id' => $store->id, 'movementable_from_type' => InventoryStore::class, 'movementable_to_id' => $tec->id, 'movementable_to_type' => User::class]);
        $huerfano = $this->mov($item, ['movementable_from_id' => 999999999, 'movementable_from_type' => Supplier::class, 'movementable_to_id' => 999999998, 'movementable_to_type' => InventoryStore::class]);

        $pres = (new MovimientoPresentacion())->preparar(collect([$ingreso, $ajuste, $merma, $asig, $huerfano]));
        $this->assertSame(['Entrada', 'Ingreso', 'Usuario', 'Almacén'], [$pres->de($ingreso)['etiqueta'][0], $pres->de($ingreso)['documento']['texto'], $pres->de($ingreso)['origen']['tipo'], $pres->de($ingreso)['destino']['tipo']]);
        $this->assertSame('Ajuste', $pres->de($ajuste)['etiqueta'][0]);
        $this->assertSame(['Merma', 'rojo'], $pres->de($merma)['etiqueta']);
        $this->assertSame(['Entrega', 'Almacén', 'Técnico'], [$pres->de($asig)['etiqueta'][0], $pres->de($asig)['origen']['tipo'], $pres->de($asig)['destino']['tipo']]);
        $h = $pres->de($huerfano);
        $this->assertSame(['Proveedor', ''], [$h['origen']['tipo'], $h['origen']['nombre']]);
        $this->assertStringContainsString('fa-eye', MovimientoPresentacion::htmlAcciones($huerfano->id, false));
        $this->assertStringNotContainsString('fa-undo', MovimientoPresentacion::htmlAcciones($huerfano->id, false));
    }

    /** #2615 (d): lo que liberó una entrega cancelada se muestra como corrección, sin comprobante, y no se corrige. */
    public function test_entrega_cancelada_se_presenta_como_correccion(): void
    {
        config(['inventario.entregas_habilitado' => true]);
        $op = $this->conPermiso($this->u('Op'));
        $tec = $this->u('Tec');
        $store = InventoryStore::create(['name' => 'Alm canc', 'description' => 'x']);
        $item = $this->item();
        $this->stock($item, $store->id, InventoryStore::class, 10);
        $s = new EntregaMaterialService();
        $id = $s->crear('ENT', $store->id, $tec->id, [['inventory_item_id' => $item->id, 'cantidad' => 2]], $op);
        $folio = $s->detalle($id)['folio'];
        $s->cancelar($id, $op);

        $m = InventoryMovement::find(DB::table('inventario_entrega_lineas')->where('entrega_id', $id)->value('inventory_movement_id'));
        $p = (new MovimientoPresentacion())->preparar(collect([$m]))->de($m);
        $this->assertSame(['Corrección', 'ambar'], $p['etiqueta']);
        $this->assertSame('Corrige la entrega cancelada ' . $folio, $p['documento']['texto']);
        $this->assertNull($p['documento']['url'], 'sin comprobante');
        $this->assertFalse(MovimientoPresentacion::corregible($m, $p));
        $this->assertSame('Entrega ' . $folio . ' cancelada', $m->description, 'el movimiento guardado no cambia');
    }

    /** #3371: borrar un movimiento deja en activity_log quién y la fila completa. */
    public function test_borrar_movimiento_queda_en_el_historial(): void
    {
        $item = $this->item();
        $store = InventoryStore::create(['name' => 'Alm hist', 'description' => 'x']);
        $reg = $this->u('RegHist');
        $m = $this->mov($item, ['movementable_from_id' => $reg->id, 'movementable_from_type' => User::class,
            'movementable_to_id' => $store->id, 'movementable_to_type' => InventoryStore::class]);
        $this->actingAs($this->conPermiso($this->u('OpHist')));
        $antes = \Spatie\Activitylog\Models\Activity::where('log_name', 'inventario')->where('description', 'Movimiento borrado')->count();

        $rc = new \ReflectionClass(\App\Modules\Addons\Inventario\Controllers\InventoryMovement\InventoryMovementController::class);
        $ctl = $rc->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(\App\Http\Controllers\Base\CrudModalController::class, 'data');
        $prop->setAccessible(true);
        $prop->setValue($ctl, ['model' => 'App\Models\InventoryMovement']);
        $ctl->destroy($m->id);

        $a = \Spatie\Activitylog\Models\Activity::where('log_name', 'inventario')->where('description', 'Movimiento borrado')->latest('id')->first();
        $this->assertSame($antes + 1, \Spatie\Activitylog\Models\Activity::where('log_name', 'inventario')->where('description', 'Movimiento borrado')->count());
        $this->assertSame($m->id, $a->properties['movimiento']);
        $this->assertSame($m->inventory_item_id, $a->properties['antes']['inventory_item_id']);
        $this->assertNotNull($a->causer_id);
    }
}
