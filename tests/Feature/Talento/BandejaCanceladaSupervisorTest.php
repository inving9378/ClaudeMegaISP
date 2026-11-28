<?php

namespace Tests\Feature\Talento;

use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Services\Supervision\AlcanceSupervisionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

/**
 * Item #1917 (S4.3 de #1867): la orden «Cancelada, pendiente de supervisor» (cancelada por quien no puede
 * eliminar) aparece solo en la bandeja del supervisor del técnico (y roles altos), que la elimina o la
 * regresa. Datos sintéticos; correr SOLO por nombre de archivo contra megaisp_test.
 */
class BandejaCanceladaSupervisorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        $area = TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => 'planta_externa',
            'talento_area_id' => $area->id, 'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id'),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
    }

    private function colaborador(): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    private function usuario(array $permisos): User
    {
        $u = User::find($this->colaborador()->user_id);
        $u->givePermissionTo($permisos);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $u;
    }

    private function orden(TalentoColaborador $c): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'ToDo', 'talento_type_id' => $this->tipo->id,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $c->user_id]);

        return $id;
    }

    private function bandeja(User $u): array
    {
        return collect($this->actingAs($u)->getJson('/talento/api/ordenes?status=incidencia&per_page=50')
            ->assertOk()->json('data'))->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_cancelada_sin_permiso_llega_solo_al_supervisor_del_tecnico_y_este_la_elimina(): void
    {
        $alcance = app(AlcanceSupervisionService::class);
        $tecnico = $this->colaborador();
        $operador = $this->usuario(['talento.work_orders.view', 'talento.ordenes.editar']); // sin eliminar
        $jefe = $this->usuario(['talento.work_orders.view', 'talento.ordenes.editar', 'talento.ordenes.eliminar']);
        $ajeno = $this->usuario(['talento.work_orders.view', 'talento.ordenes.editar', 'talento.ordenes.eliminar']);
        $orden = $this->orden($tecnico);

        // El operador (supervisor de paso) la cancela: no puede eliminar, así que queda pendiente de supervisor.
        $alcance->asignar($tecnico->user_id, $operador->id);
        $this->actingAs($operador)->postJson("/talento/api/ordenes/{$orden}/cancelada", [])->assertOk();
        $this->assertSame(1, DB::table('talento_work_order_incidents')->where('tarea_id', $orden)->whereNull('atendida_at')->count());
        $this->actingAs($operador)->deleteJson("/talento/api/ordenes/{$orden}", ['motivo' => 'otro', 'detalle' => 'x'])->assertStatus(403);

        // El supervisor directo del técnico la ve en su bandeja; quien no es de su equipo, no.
        $alcance->asignar($tecnico->user_id, $jefe->id);
        $this->assertContains($orden, $this->bandeja($jefe));
        $this->assertNotContains($orden, $this->bandeja($ajeno));
        $this->actingAs($ajeno)->deleteJson("/talento/api/ordenes/{$orden}", ['motivo' => 'otro', 'detalle' => 'x'])->assertStatus(403);

        // Y la elimina: sale de la bandeja y queda con borrado lógico.
        $this->actingAs($jefe)->deleteJson("/talento/api/ordenes/{$orden}", ['motivo' => 'cliente_cancelo', 'detalle' => 'x'])->assertOk();
        $this->assertNotNull(DB::table('tasks')->where('id', $orden)->value('deleted_at'));
        $this->assertNotContains($orden, $this->bandeja($jefe));
    }

    public function test_supervisor_la_regresa_al_tecnico(): void
    {
        $alcance = app(AlcanceSupervisionService::class);
        $tecnico = $this->colaborador();
        $jefe = $this->usuario(['talento.work_orders.view', 'talento.ordenes.editar']);
        $alcance->asignar($tecnico->user_id, $jefe->id);
        $orden = $this->orden($tecnico);

        $this->actingAs($jefe)->postJson("/talento/api/ordenes/{$orden}/cancelada", [])->assertOk();
        $this->assertContains($orden, $this->bandeja($jefe));

        $this->actingAs($jefe)->postJson("/talento/api/ordenes/{$orden}/incidencia/regresar")->assertOk();
        $this->assertNotContains($orden, $this->bandeja($jefe));
        $this->assertNull(DB::table('tasks')->where('id', $orden)->value('deleted_at'));
    }

    public function test_rol_alto_la_ve_en_su_bandeja(): void
    {
        $admin = User::find($this->colaborador()->user_id);
        $admin->assignRole('super-administrator');
        $admin->givePermissionTo(['talento.work_orders.view', 'talento.ordenes.editar']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $orden = $this->orden($this->colaborador());

        $this->actingAs($admin)->postJson("/talento/api/ordenes/{$orden}/cancelada", [])->assertOk();
        $this->assertContains($orden, $this->bandeja($admin));
    }
}
