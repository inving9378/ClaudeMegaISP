<?php

namespace Tests\Feature\Talento;

use App\Models\Task;
use App\Models\User;
use App\Modules\Addons\Talento\Models\TalentoArea;
use App\Modules\Addons\Talento\Models\TalentoColaborador;
use App\Modules\Addons\Talento\Models\TalentoWorkOrderType;
use App\Modules\Addons\Talento\Services\AlcanceOrdenesService;
use App\Modules\Addons\Talento\Services\AvisoOrdenColaborador;
use App\Services\Supervision\AlcanceSupervisionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\CreatesApplication;

/**
 * 3-dic-2026: Mostrador y su supervisora, con talento.work_orders.manage, ven y asignan órdenes de
 * cualquier técnico; validar sigue siendo solo de su equipo. Datos sintéticos; correr SOLO por nombre de
 * archivo contra megaisp_test (transacción que se deshace).
 */
class AsignarTecnicosMostradorTest extends TestCase
{
    use CreatesApplication, DatabaseTransactions;

    private TalentoWorkOrderType $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName(), 'Solo sobre una BD de pruebas');
        // Avisos de la orden: sin push, campanita ni WhatsApp.
        $this->app->instance(AvisoOrdenColaborador::class, new class extends AvisoOrdenColaborador {
            public function __construct() {}

            public function asignada(Task $task, User $usuario, string $tipoNombre, ?Carbon $inicio, string $contexto = 'al crear orden'): void {}
        });
        $area = TalentoArea::create(['nombre' => 'Área sintética ' . Str::random(6), 'active' => true]);
        $this->tipo = TalentoWorkOrderType::create([
            'name' => 'Tipo sintético ' . Str::random(6), 'category' => 'campo', 'area' => 'planta_externa',
            'talento_area_id' => $area->id, 'project_id' => DB::table('projects')->whereNull('deleted_at')->value('id')
                ?? DB::table('projects')->insertGetId(['title' => 'Proyecto sintético', 'project_lead' => 'Prueba', 'created_at' => now(), 'updated_at' => now()]),
            'points' => 0, 'is_billable' => false, 'requires_validation' => true, 'active' => true,
        ]);
    }

    private function colaborador(array $roles = []): TalentoColaborador
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Sintético', 'father_last_name' => Str::random(6), 'email' => Str::random(10) . '@example.test',
            'login_user' => 'sint_' . Str::random(8), 'password' => 'x', 'estado' => 'activo',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($roles as $rol) {
            User::find($id)->assignRole(Role::findOrCreate($rol, 'web'));
        }

        return TalentoColaborador::query()->forceCreate(['user_id' => $id, 'type' => 'interno', 'status' => 'active']);
    }

    /** Usuario con colaborador propio, los roles y permisos dados, y sin nadie en su equipo. */
    private function usuario(array $roles, array $permisos): User
    {
        $u = User::find($this->colaborador($roles)->user_id);
        $u->givePermissionTo($permisos);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh();
    }

    private function tecnico(): TalentoColaborador
    {
        return $this->colaborador(['Tecnico']);
    }

    private function orden(TalentoColaborador $c): int
    {
        $id = DB::table('tasks')->insertGetId([
            'title' => 'Orden sintética', 'status' => 'Done', 'talento_type_id' => $this->tipo->id,
            'start_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('task_user')->insert(['task_id' => $id, 'user_id' => $c->user_id]);

        return $id;
    }

    private function idsAsignables(User $u): array
    {
        return collect($this->actingAs($u)->postJson('/talento/api/ordenes/asignables')->assertOk()->json())
            ->flatMap(fn ($grupo) => collect($grupo['personas'])->pluck('id'))->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    private function horario(User $u, TalentoColaborador $c)
    {
        return $this->actingAs($u)->getJson('/talento/api/ordenes/horario?fecha=' . now()->toDateString() . '&colaborador_id=' . $c->id);
    }

    public function test_mostrador_que_gestiona_ordenes_ve_asigna_y_crea_para_cualquier_tecnico(): void
    {
        $mostrador = $this->usuario(['Mostrador'], ['talento.work_orders.manage', 'talento.work_orders.view', 'task_add_task']);
        $ajeno = $this->tecnico();
        $orden = $this->orden($ajeno);

        $this->assertNull(app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($mostrador));
        $this->assertContains($ajeno->id, $this->idsAsignables($mostrador));
        $this->horario($mostrador, $ajeno)->assertOk();
        $this->actingAs($mostrador)->getJson('/talento/api/ordenes?colaborador_id=' . $ajeno->id)->assertOk();
        $this->actingAs($mostrador)->getJson('/talento/api/ordenes/' . $orden)->assertOk();

        $this->actingAs($mostrador)->postJson('/talento/api/ordenes', [
            'colaborador_id' => $ajeno->id, 'type_id' => $this->tipo->id,
            'scheduled_at' => now()->addDay()->toDateString() . ' 10:00', 'notes' => 'Orden sintética', 'estimado_minutos' => 60,
        ])->assertSuccessful();
        $this->assertTrue(Task::where('talento_type_id', $this->tipo->id)->whereHas('users', fn ($q) => $q->where('users.id', $ajeno->user_id))->where('id', '!=', $orden)->exists());
    }

    public function test_supervisora_de_mostrador_igual_pero_no_valida_ordenes_de_otro_equipo(): void
    {
        $supervisora = $this->usuario(['SUPERVISOR_MOSTRADOR'], ['talento.work_orders.manage', 'talento.work_orders.view', 'talento.work_orders.validate']);
        $ajeno = $this->tecnico();
        $orden = $this->orden($ajeno);

        $this->assertContains($ajeno->id, $this->idsAsignables($supervisora));
        $this->horario($supervisora, $ajeno)->assertOk();
        $this->actingAs($supervisora)->getJson('/talento/api/ordenes/' . $orden)->assertOk();

        // Validar le toca al supervisor del técnico.
        $this->actingAs($supervisora)->postJson('/talento/api/ordenes/' . $orden . '/validate')->assertStatus(403);
        // Los pasos en casa del cliente (firma, aceptación…) también siguen por equipo.
        $this->assertNotContains($ajeno->id, app(AlcanceOrdenesService::class)->colaboradorIdsDelEquipo($supervisora) ?? []);
    }

    public function test_quien_gestiona_ordenes_sin_rol_de_mostrador_sigue_limitado_a_su_equipo(): void
    {
        $otro = $this->usuario([], ['talento.work_orders.manage', 'talento.work_orders.view']);
        $ajeno = $this->tecnico();
        $orden = $this->orden($ajeno);

        $this->assertNotNull(app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($otro));
        $this->assertNotContains($ajeno->id, $this->idsAsignables($otro));
        $this->horario($otro, $ajeno)->assertStatus(403);
        $this->actingAs($otro)->getJson('/talento/api/ordenes/' . $orden)->assertStatus(403);
    }

    public function test_mostrador_sin_gestionar_ordenes_no_gana_nada(): void
    {
        // El rol Mostrador trae talento.work_orders.manage; aquí se le quita dentro de la transacción.
        Role::findOrCreate('Mostrador', 'web')->revokePermissionTo('talento.work_orders.manage');
        $mostrador = $this->usuario(['Mostrador'], ['talento.work_orders.view']);
        $this->assertFalse($mostrador->can('talento.work_orders.manage'));
        $ajeno = $this->tecnico();
        $orden = $this->orden($ajeno);

        $this->assertNotNull(app(AlcanceOrdenesService::class)->colaboradorIdsVisibles($mostrador));
        $this->assertNotContains($ajeno->id, $this->idsAsignables($mostrador));
        $this->actingAs($mostrador)->getJson('/talento/api/ordenes/' . $orden)->assertStatus(403);
    }

    public function test_mostrador_no_es_rol_alto_y_los_roles_altos_no_cambian(): void
    {
        $this->assertSame(['Administrador', 'super-administrator', 'DESARROLLADOR'], AlcanceSupervisionService::ROLES_ALTOS);
        $mostrador = $this->usuario(['Mostrador', 'SUPERVISOR_MOSTRADOR'], ['talento.work_orders.manage']);
        $this->assertFalse(app(AlcanceSupervisionService::class)->esRolAlto($mostrador));
        $this->assertSame([], app(AlcanceSupervisionService::class)->idsVisiblesPara($mostrador));
    }
}
