<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Services\CustodiaMaterialService;
use App\Modules\Addons\Talento\Support\ReglasPlantillaAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * #1202 punto 4: el material de la orden ligado a un artículo del inventario (por pieza) sale de la
 * custodia del responsable al validarse la orden; si no alcanza, se descuenta lo que hay y queda el
 * faltante. Datos sintéticos; correr SOLO por nombre (megaisp_test, transacción que se deshace).
 */
class DescuentoCustodiaTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private int $supervisorId;

    private int $tecnicoId;

    private int $articulo;

    private int $tareaId;

    /** [ligado al inventario, sin ligar (en paquete)] */
    private array $materiales = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Permission::firstOrCreate(['name' => 'talento.work_orders.validate', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['unificacion.interruptores.validacion_separada' => true, 'unificacion.interruptores.ordenes_equipo' => false]);

        $this->supervisorId = $this->usuario(['talento.work_orders.validate']);
        $colSupervisor = $this->colaborador($this->supervisorId);
        $this->tecnicoId = $this->usuario();
        $this->colaborador($this->tecnicoId, $colSupervisor);

        $tipoInventario = DB::table('inventory_item_types')->insertGetId([
            'name' => 'CINCHO SINTÉTICO ' . Str::random(4), 'type' => 'material', 'categoria' => 'material',
            'created_by' => $this->supervisorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->articulo = DB::table('inventory_items')->insertGetId([
            'name' => 'CINCHO SINTÉTICO 25 CM', 'created_by' => $this->supervisorId, 'inventory_item_type_id' => $tipoInventario,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $tipo = DB::table('talento_work_order_types')->insertGetId([
            'name' => 'Orden sintética ' . Str::random(6), 'category' => 'campo', 'area' => 'planta_externa',
            'points' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->tareaId = DB::table('tasks')->insertGetId([
            'title' => 'Orden de prueba', 'status' => 'InProgress', 'tipo' => 'campo', 'talento_type_id' => $tipo,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $this->tareaId, 'user_id' => $this->tecnicoId]);
        foreach ([['Cinchos', $this->articulo], ['Fibra (carrete)', null]] as $i => [$label, $articulo]) {
            $this->materiales[] = DB::table('talento_work_order_checklist_items')->insertGetId([
                'tarea_id' => $this->tareaId, 'label' => $label, 'inventory_item_id' => $articulo, 'sort_order' => $i,
                'checked' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function usuario(array $permisos = []): int
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permisos && User::find($id)->givePermissionTo($permisos);

        return $id;
    }

    private function colaborador(int $userId, ?int $supervisorId = null): int
    {
        return DB::table('talento_colaboradores')->insertGetId([
            'user_id' => $userId, 'type' => 'interno', 'status' => 'active', 'supervisor_id' => $supervisorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function custodia(int $userId, int $piezas): void
    {
        DB::table('inventory_item_stocks')->insert([
            'inventory_item_id' => $this->articulo, 'modelable_type' => User::class, 'modelable_id' => $userId,
            'current_stock' => $piezas, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Piezas que le quedan (0 si el renglón se borró al llegar a cero, como hace Inventario). */
    private function piezas(int $userId): int
    {
        return (int) DB::table('inventory_item_stocks')->where(['inventory_item_id' => $this->articulo, 'modelable_type' => User::class, 'modelable_id' => $userId])
            ->whereNull('deleted_at')->sum('current_stock');
    }

    private function como(int $userId): static
    {
        Sanctum::actingAs(User::find($userId));

        return $this;
    }

    /** El técnico anota lo usado y termina la orden. */
    private function terminar(int $cinchos, $fibra = 150): void
    {
        $this->como($this->tecnicoId)->putJson("/talento/api/ots/{$this->tareaId}/datos-cierre", ['datos' => [], 'checklist' => [
            ['id' => $this->materiales[0], 'cantidad_usada' => $cinchos], ['id' => $this->materiales[1], 'cantidad_usada' => $fibra],
        ]])->assertOk();
        $this->como($this->tecnicoId)->postJson("/talento/api/ots/{$this->tareaId}/completar")->assertOk();
    }

    private function renglon(int $i): object
    {
        return DB::table('talento_work_order_checklist_items')->find($this->materiales[$i]);
    }

    public function test_al_validar_el_supervisor_sale_de_la_custodia_del_tecnico(): void
    {
        $this->custodia($this->tecnicoId, 8);

        // Por pieza: un decimal no se acepta.
        $this->como($this->tecnicoId)->putJson("/talento/api/ots/{$this->tareaId}/datos-cierre", ['datos' => [], 'checklist' => [
            ['id' => $this->materiales[0], 'cantidad_usada' => '2.5'],
        ]])->assertStatus(422)->assertJsonStructure(['errors' => ['checklist.0']]);

        $this->terminar(5);
        $this->assertSame(8, $this->piezas($this->tecnicoId), 'terminada sin validar: todavía no se descuenta');

        $this->como($this->supervisorId)->postJson("/talento/api/revision/ordenes/{$this->tareaId}/validar")->assertOk();

        $this->assertSame(3, $this->piezas($this->tecnicoId));
        $cinchos = $this->renglon(0);
        $this->assertSame(5, (int) $cinchos->custodia_descontada);
        $this->assertSame(0, (int) $cinchos->custodia_faltante);
        $this->assertSame($this->tecnicoId, (int) $cinchos->custodia_user_id);
        $mov = DB::table('inventory_movements')->find($cinchos->custodia_movimiento_id);
        $this->assertSame('Salida', $mov->type);
        $this->assertSame('5', (string) $mov->quantity);
        $this->assertSame([User::class, $this->tecnicoId, 'App\Models\Task', $this->tareaId, 'accepted'],
            [$mov->movementable_from_type, (int) $mov->movementable_from_id, $mov->movementable_to_type, (int) $mov->movementable_to_id, $mov->status]);
        $this->assertSame("Orden #{$this->tareaId}", \App\Models\InventoryMovement::find($mov->id)->hacia);
        $this->assertNull($this->renglon(1)->custodia_at, 'lo que viene en paquete no se descuenta');

        // El técnico lo ve en la orden.
        $checklist = $this->como($this->tecnicoId)->getJson("/talento/api/ots/{$this->tareaId}")->assertOk()->json('ot.plantilla.checklist');
        $this->assertTrue($checklist[0]['por_pieza']);
        $this->assertSame(['descontada' => 5, 'faltante' => 0], $checklist[0]['custodia']);
        $this->assertFalse($checklist[1]['por_pieza']);

        // Una sola vez.
        app(CustodiaMaterialService::class)->descontarAlValidar(\App\Models\Task::find($this->tareaId));
        $this->assertSame(3, $this->piezas($this->tecnicoId));
    }

    public function test_si_no_alcanza_descuenta_lo_que_hay_y_deja_el_faltante(): void
    {
        $this->custodia($this->tecnicoId, 3);
        $this->terminar(5);

        $this->como($this->supervisorId)->postJson("/talento/api/revision/ordenes/{$this->tareaId}/validar")->assertOk();

        $this->assertNotNull(DB::table('tasks')->where('id', $this->tareaId)->value('validated_at'), 'la orden se valida igual');
        $this->assertSame(0, $this->piezas($this->tecnicoId), 'nunca en negativo');
        $cinchos = $this->renglon(0);
        $this->assertSame([3, 2], [(int) $cinchos->custodia_descontada, (int) $cinchos->custodia_faltante]);
        $aviso = DB::table('activity_log')->where('log_name', 'talento')->where('subject_id', $this->tareaId)
            ->where('description', 'like', 'Material faltante%')->first();
        $this->assertNotNull($aviso, 'queda para que almacén lo revise');
        $this->assertSame(2, json_decode($aviso->properties, true)['faltantes'][0]['faltante']);
    }

    public function test_sin_custodia_no_se_mueve_nada_y_todo_queda_como_faltante(): void
    {
        $this->terminar(4);
        $this->como($this->supervisorId)->postJson("/talento/api/revision/ordenes/{$this->tareaId}/validar")->assertOk();

        $cinchos = $this->renglon(0);
        $this->assertSame([0, 4], [(int) $cinchos->custodia_descontada, (int) $cinchos->custodia_faltante]);
        $this->assertNull($cinchos->custodia_movimiento_id);
    }

    public function test_sin_la_revision_del_supervisor_se_descuenta_al_terminar(): void
    {
        config(['unificacion.interruptores.validacion_separada' => false]);
        $this->custodia($this->tecnicoId, 10);

        $this->terminar(6);

        $this->assertNotNull(DB::table('tasks')->where('id', $this->tareaId)->value('validated_at'));
        $this->assertSame(4, $this->piezas($this->tecnicoId));
    }

    public function test_en_equipo_sale_del_responsable_y_no_del_auxiliar(): void
    {
        $auxiliarId = $this->usuario();
        $this->colaborador($auxiliarId);
        DB::table('task_user')->insert(['task_id' => $this->tareaId, 'user_id' => $auxiliarId]);
        $this->custodia($this->tecnicoId, 8);
        $this->custodia($auxiliarId, 8);

        $this->terminar(5);
        $this->como($this->supervisorId)->postJson("/talento/api/revision/ordenes/{$this->tareaId}/validar")->assertOk();

        $this->assertSame(3, $this->piezas($this->tecnicoId));
        $this->assertSame(8, $this->piezas($auxiliarId));
    }

    public function test_la_plantilla_solo_liga_articulos_que_existen(): void
    {
        $r = ReglasPlantillaAdmin::normalizar([], [
            ['label' => 'Cinchos', 'inventory_item_id' => $this->articulo],
            ['label' => 'Carrete'],
            ['label' => 'Borrado', 'inventory_item_id' => 999999999],
        ]);
        $this->assertSame($this->articulo, $r['checklist'][0]['inventory_item_id']);
        $this->assertNull($r['checklist'][1]['inventory_item_id']);
        $this->assertArrayHasKey('checklist.2.inventory_item_id', $r['errors']);
        $this->assertArrayNotHasKey('checklist.0.inventory_item_id', $r['errors']);
    }
}
