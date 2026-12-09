<?php

namespace Tests\Feature\Inventario;

use App\Models\InventoryItem;
use App\Models\InventoryItemStock;
use App\Models\InventoryStore;
use App\Models\User;
use App\Modules\Addons\Inventario\Services\CambioDesgasteService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * #2542 (E7 de #2516) — cambio de herramienta por desgaste: la usada queda de baja como dañada (sin borrarse) y la
 * nueva sale pendiente de confirmar por el flujo de #2537, con historial completo. Datos inventados.
 * Correr SOLO por nombre de archivo contra megaisp_test.
 */
class CambioDesgasteTest extends TestCase
{
    use DatabaseTransactions;

    private CambioDesgasteService $s;

    protected function setUp(): void
    {
        parent::setUp();
        // El .env del 80 puede traer claves encendidas: cada prueba fija las suyas.
        config(['inventario.candado_por_nivel' => false, 'inventario.entregas_colaborador.activo' => true,
            'inventario.entregas_colaborador.horas_vencimiento' => 24, 'inventario.entregas_colaborador.intentos_codigo' => 5,
            'inventario.cambios_desgaste.activo' => true]);
        Notification::fake();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->s = new CambioDesgasteService();
    }

    private function u(string $n, bool $operador = false): User
    {
        $u = new User();
        $l = $n . '_' . Str::lower(Str::random(6));
        $u->forceFill(['name' => $n, 'email' => $l . '@prueba.test', 'login_user' => $l, 'password' => 'x'])->save();
        if ($operador) {
            \Spatie\Permission\Models\Permission::findOrCreate('inventory_movement_add_inventory_movement', 'web');
            $u->givePermissionTo('inventory_movement_add_inventory_movement');
        }

        return $u;
    }

    /** @return array{0:InventoryStore,1:InventoryItem,2:User,3:User} almacén con 5, colaborador con 2 a su cargo. */
    private function base(): array
    {
        $op = $this->u('Operador', true);
        $this->actingAs($op);
        $tipo = (int) (DB::table('inventory_item_types')->value('id') ?: DB::table('inventory_item_types')->insertGetId(['name' => 'tipo cambio', 'created_by' => $op->id, 'created_at' => now(), 'updated_at' => now()]));
        $item = InventoryItem::create(['name' => 'Herramienta prueba desgaste', 'initial_stock' => 0, 'inventory_item_type_id' => $tipo]);
        $store = InventoryStore::create(['name' => 'Alm prueba desgaste', 'description' => 'x']);
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $store->id, 'modelable_type' => InventoryStore::class, 'current_stock' => 5]);
        $col = $this->u('Colaborador');
        InventoryItemStock::create(['inventory_item_id' => $item->id, 'modelable_id' => $col->id, 'modelable_type' => User::class, 'current_stock' => 2]);

        return [$store, $item, $col, $op];
    }

    private function cur(InventoryItem $item, int $id, string $type): float
    {
        return (float) (InventoryItemStock::where(['inventory_item_id' => $item->id, 'modelable_id' => $id, 'modelable_type' => $type])->value('current_stock') ?? 0);
    }

    public function test_solicitud_del_colaborador_y_proceso_del_almacen_deja_baja_y_entrega_pendiente(): void
    {
        [$store, $item, $col, $op] = $this->base();
        $movAntes = DB::table('inventory_movements')->count();

        $id = $this->s->solicitar($item->id, 1, 'Punta gastada', $col);
        $this->assertSame('solicitado', DB::table('inventario_cambios_desgaste')->where('id', $id)->value('estado'));

        $this->s->procesar($id, $store->id, $op);
        $c = DB::table('inventario_cambios_desgaste')->where('id', $id)->first();

        $this->assertSame('completado', $c->estado);
        $this->assertStringStartsWith('BAJ-', $c->baja_folio);
        $this->assertNotNull($c->entrega_id);
        $this->assertSame($op->id, (int) $c->resuelto_por_user_id);
        $this->assertSame('Punta gastada', $c->motivo);

        // La usada sale de la custodia del colaborador; su renglón de existencia sigue ahí (no se borra).
        $this->assertSame(1.0, $this->cur($item, $col->id, User::class));
        $this->assertTrue(InventoryItemStock::where(['inventory_item_id' => $item->id, 'modelable_id' => $col->id, 'modelable_type' => User::class])->exists());

        // La baja queda como movimiento con condición dañada y motivo.
        $mov = DB::table('inventory_movements')->where('id', $c->baja_movement_id)->first();
        $this->assertNotNull($mov);
        $this->assertStringContainsString('dañada', $mov->description);
        $this->assertStringContainsString('Punta gastada', $mov->description);
        $this->assertGreaterThan($movAntes, DB::table('inventory_movements')->count());

        // La nueva: entrega con folio, pendiente de confirmar, sin mover aún al colaborador.
        $e = DB::table('inventario_entregas')->where('id', $c->entrega_id)->first();
        $this->assertStringStartsWith('ENT-', $e->folio);
        $this->assertSame('pendiente', $e->estado);
        $this->assertSame(5.0, $this->cur($item, $store->id, InventoryStore::class), 'La existencia del almacén no se pierde: queda apartada.');

        // Historial completo en el listado.
        $fila = collect($this->s->listar(['folio' => $c->folio])['filas'])->firstWhere('id', $id);
        $this->assertSame($c->baja_folio, $fila['baja_folio']);
        $this->assertSame($e->folio, $fila['entrega_folio']);
        $this->assertSame('Cambiado', $fila['estado_txt']);
    }

    public function test_desde_almacen_procesa_en_el_mismo_acto(): void
    {
        [$store, $item, $col, $op] = $this->base();
        $id = $this->s->cambiarDesdeAlmacen($store->id, $col->id, $item->id, 2, 'Mango roto', $op);
        $c = DB::table('inventario_cambios_desgaste')->where('id', $id)->first();

        $this->assertSame('almacen', $c->origen);
        $this->assertSame('completado', $c->estado);
        $this->assertSame(0.0, $this->cur($item, $col->id, User::class));
        $this->assertSame('pendiente', DB::table('inventario_entregas')->where('id', $c->entrega_id)->value('estado'));
    }

    public function test_no_cambia_mas_de_lo_que_tiene_ni_sin_motivo_ni_dos_veces(): void
    {
        [$store, $item, $col, $op] = $this->base();

        try {
            $this->s->solicitar($item->id, 3, 'x', $col);
            $this->fail('Debió rechazar más de lo que tiene a su cargo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cantidad', $e->errors());
        }
        try {
            $this->s->solicitar($item->id, 1, '  ', $col);
            $this->fail('Debió pedir motivo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('motivo', $e->errors());
        }

        $id = $this->s->solicitar($item->id, 1, 'Desgaste', $col);
        $this->s->procesar($id, $store->id, $op);
        $this->expectException(ValidationException::class);
        $this->s->procesar($id, $store->id, $op);
    }

    public function test_rechazo_no_mueve_existencias(): void
    {
        [$store, $item, $col, $op] = $this->base();
        $id = $this->s->solicitar($item->id, 1, 'Desgaste', $col);
        $this->s->rechazar($id, 'Aún sirve', $op);

        $this->assertSame('rechazado', DB::table('inventario_cambios_desgaste')->where('id', $id)->value('estado'));
        $this->assertSame(2.0, $this->cur($item, $col->id, User::class));
        $this->assertSame(5.0, $this->cur($item, $store->id, InventoryStore::class));
    }

    public function test_solicitud_de_mi_inventario_llega_al_almacen_y_queda_atendida_al_cambiar(): void
    {
        [$store, $item, $col, $op] = $this->base();
        // La solicitud que deja la pestaña «Mi inventario» (#2538).
        $sol = DB::table('inventario_solicitudes_colaborador')->insertGetId(['tipo' => 'cambio_desgaste', 'estado' => 'pendiente',
            'user_id' => $col->id, 'inventory_item_id' => $item->id, 'inventory_store_id' => $store->id, 'cantidad' => 1,
            'motivo' => 'Filo gastado', 'created_at' => now(), 'updated_at' => now()]);

        $id = $this->s->registrarDesdeMiInventario($col->id, $item->id, 1, 'Filo gastado');
        $this->assertNotNull($id);
        $this->assertNull($this->s->registrarDesdeMiInventario($col->id, $item->id, 1, 'Otra vez'), 'No se duplica si ya hay uno abierto.');

        $this->s->procesar($id, $store->id, $op);
        $s = DB::table('inventario_solicitudes_colaborador')->where('id', $sol)->first();
        $this->assertSame('atendida', $s->estado);
        $this->assertSame($op->id, (int) $s->atendida_por_user_id);

        config(['inventario.cambios_desgaste.activo' => false]);
        $this->assertNull($this->s->registrarDesdeMiInventario($col->id, $item->id, 1, 'Apagado'), 'Con la clave apagada no abre nada.');
    }

    public function test_clave_apagada_da_404(): void
    {
        config(['inventario.cambios_desgaste.activo' => false]);
        $op = $this->u('Operador', true);
        // Con permiso de ver movimientos (el de la ruta), para que el 404 sea de la clave y no del permiso.
        \Spatie\Permission\Models\Permission::findOrCreate('inventory_movement_view_inventory_movement', 'web');
        $op->givePermissionTo('inventory_movement_view_inventory_movement');
        $this->actingAs($op)->getJson('/inventory/cambios_desgaste/datos')->assertNotFound();
    }
}
